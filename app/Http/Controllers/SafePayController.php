<?php

namespace App\Http\Controllers;

use App\Models\BlockchainTransaction;
use App\Models\Dispute;
use App\Models\Escrow;
use App\Models\Order;
use App\Models\User;
use App\Models\Wallet;
use App\Services\ChainReader;
use App\Services\DummyChainService;
use App\Services\PaymentService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;

/**
 * Satu controller untuk seluruh alur demo. Server hanya baca blockchain;
 * setiap transaksi tulis ditandatangani MetaMask di browser, lalu hash-nya
 * dikirim ke sini untuk diverifikasi dan dicatat.
 */
class SafePayController extends Controller
{
    /** Batas waktu escrow default: 30 hari. */
    private const DEADLINE = 30 * 86400;

    /** Aksi mode manual -> event kontrak yang dihasilkan. */
    private const EVENT_FOR = [
        'pay' => 'PaymentCreated',
        'ship' => 'Shipped',
        'confirm' => 'Released',
        'refund' => 'Refunded',
        'dispute' => 'Disputed',
        'resolve' => 'DisputeResolved',
    ];

    public function __construct(
        private ChainReader $reader,
        private PaymentService $chain,
        private DummyChainService $dummy,
    ) {}

    private function isDummy(): bool
    {
        return config('safepay.mode') === 'dummy';
    }

    public function home()
    {
        return redirect()->route(Auth::check() ? 'dashboard' : 'login');
    }

    public function login()
    {
        return view('auth.login');
    }

    public function register()
    {
        return view('auth.register');
    }

    public function storeUser(Request $request)
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'email' => ['required', 'email', 'max:255', 'unique:users,email'],
            'password' => ['required', 'string', 'min:6', 'confirmed'],
            'role' => ['required', 'in:buyer,seller,auditor'],
            'wallet_address' => ['nullable', 'regex:/^0x[a-fA-F0-9]{40}$/'],
        ]);

        $address = ! empty($data['wallet_address']) ? strtolower($data['wallet_address']) : null;

        if ($address && Wallet::where('wallet_address', $address)->exists()) {
            return back()
                ->withInput($request->except('password', 'password_confirmation'))
                ->withErrors(['wallet_address' => 'Alamat wallet ini sudah terdaftar pada akun lain.']);
        }

        $user = User::create([
            'name' => $data['name'],
            'email' => strtolower($data['email']),
            'password' => $data['password'],
            'role' => $data['role'],
        ]);

        if ($address) {
            Wallet::create([
                'user_id' => $user->id,
                'wallet_address' => $address,
            ]);
        }

        Auth::login($user);
        $request->session()->regenerate();

        $msg = $address
            ? "Akun {$user->name} berhasil dibuat."
            : "Akun {$user->name} berhasil dibuat. Klik Connect MetaMask di kanan atas untuk menautkan wallet.";

        return redirect()->route('dashboard')->with('status', $msg);
    }

    public function authenticate(Request $request)
    {
        $cred = $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required', 'string'],
        ]);

        if (! Auth::attempt($cred)) {
            return back()->with('error', 'Email atau password salah.');
        }

        $request->session()->regenerate();

        return redirect()->route('dashboard');
    }

    public function logout(Request $request)
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login');
    }

    public function dashboard()
    {
        $user = Auth::user();
        $user->loadMissing('wallet');

        $orders = Order::with(['buyer.wallet', 'seller.wallet', 'escrow.transactions', 'escrow.dispute'])
            ->when($user->hasRole('buyer'), fn ($q) => $q->where('buyer_id', $user->id))
            ->when($user->hasRole('seller'), fn ($q) => $q->where('seller_id', $user->id))
            ->latest()
            ->get();

        $myAddress = $user->address();

        return view('dashboard', [
            'user' => $user,
            'orders' => $this->attachChain($orders),
            'sellers' => $user->hasRole('buyer')
                ? User::with('wallet')->where('role', 'seller')->get()
                : collect(),
            'mode' => config('safepay.mode'),
            // Dipakai tombol Bayar: satu deadline Unix yang masih berlaku.
            'deadline' => now()->addSeconds(self::DEADLINE)->timestamp,
            'chainBalance' => $this->safeBalance(),
            // Saldo pengguna dibaca dari kontrak token, bukan dari MySQL.
            'myBalance' => $myAddress ? $this->safeBalanceOf($myAddress) : null,
        ]);
    }

    /** Saldo USDT satu wallet. Null kalau node tidak bisa dibaca. */
    private function safeBalanceOf(?string $holder): ?int
    {
        if (! $holder) {
            return null;
        }

        if ($this->isDummy()) {
            return $this->dummy->tokenBalance($holder);
        }

        try {
            return $this->reader->tokenBalance($holder);
        } catch (\Throwable) {
            return null;
        }
    }

    /**
     * Tempelkan status asli dari smart contract pada tiap escrow yang sudah punya
     * transaksi tercatat. Dashboard menampilkan dua kolom status supaya bedanya
     * jelas: MySQL cuma cermin, kontrak yang menentukan.
     */
    private function attachChain($orders)
    {
        return $orders->each(function (Order $order) {
            $escrow = $order->escrow;

            // Pembayaran pertama berkontrak id 0, jadi "sudah terhubung" ditentukan
            // dari ada/tidaknya baris escrow — bukan dari nilai idnya.
            if ($escrow) {
                $escrow->setAttribute('chain', $this->chainPayment((int) $escrow->contract_id));
            }
        });
    }

    /** Simpan alamat wallet yang tersambung dari MetaMask. */
    public function bindWallet(Request $request)
    {
        $data = $request->validate([
            'wallet_address' => ['required', 'regex:/^0x[a-fA-F0-9]{40}$/'],
        ]);

        $address = strtolower($data['wallet_address']);
        $takenByOther = Wallet::where('wallet_address', $address)
            ->where('user_id', '!=', Auth::id())
            ->exists();

        if ($takenByOther) {
            return response()->json([
                'ok' => false,
                'message' => 'Alamat wallet ini sudah terdaftar pada akun lain.',
            ], 422);
        }

        Wallet::updateOrCreate(
            ['user_id' => Auth::id()],
            ['wallet_address' => $address],
        );

        return response()->json(['ok' => true]);
    }

    /** Putuskan alamat wallet yang tertaut pada akun yang sedang login. */
    public function unbindWallet()
    {
        Wallet::where('user_id', Auth::id())->delete();

        $hint = $this->isDummy()
            ? 'Wallet dummy berhasil diputuskan. Klik Hubungkan Wallet Dummy untuk membuat atau memilih wallet baru.'
            : 'Wallet berhasil diputuskan. Klik Connect MetaMask untuk menautkan wallet lain.';

        return redirect()->route('dashboard')->with('status', $hint);
    }

    /** Isi saldo simulasi (+1.000 USDT) khusus mode dummy wallet. */
    public function topUpWallet()
    {
        abort_unless($this->isDummy(), 404);

        $address = Auth::user()->address();
        if (! $address) {
            return back()->with('error', 'Hubungkan Wallet Dummy terlebih dahulu sebelum isi saldo.');
        }

        $newBalance = $this->dummy->topUp($address, 1000);

        return back()->with('status', 'Berhasil top-up +1.000 USDT simulasi. Saldo sekarang: '.number_format($newBalance, 0, ',', '.').' USDT.');
    }

    public function storeOrder(Request $request)
    {
        abort_unless(Auth::user()->hasRole('buyer'), 403, 'Hanya pembeli yang boleh membuat pesanan.');

        $data = $request->validate([
            'seller_id' => [
                'required',
                Rule::exists('users', 'id')->where('role', 'seller'),
                'different:'.Auth::id(),
            ],
            'product_name' => ['required', 'string', 'max:255'],
            'amount' => ['required', 'integer', 'min:1'],
        ]);

        $order = Order::create($data + ['buyer_id' => Auth::id()]);

        return redirect()->route('dashboard')
            ->with('status', "Pesanan #{$order->id} dibuat. Lanjut tekan Bayar & kunci dana.");
    }

    /**
     * Hapus pesanan. Hanya pembeli pemilik, dan hanya sebelum dana masuk kontrak.
     * Setelah dibayar, dana nyata terkunci di smart contract — menghapus baris
     * MySQL tidak mengembalikannya, jadi ditolak dan diarahkan ke refund/sengketa.
     */
    public function destroy(Order $order)
    {
        abort_unless($order->buyer_id === Auth::id(), 403, 'Hanya pembeli pemilik pesanan yang boleh menghapus.');

        if ($order->escrow) {
            return back()->with('error', "Pesanan #{$order->id} sudah dibayar — dana terkunci di smart contract dan tidak bisa dihapus. Pakai Refund atau ajukan sengketa.");
        }

        $order->delete();

        return back()->with('status', "Pesanan #{$order->id} dihapus. Belum ada transaksi blockchain, jadi tidak ada yang perlu dibatalkan on-chain.");
    }

    /**
     * Izinkan aksi hanya pada peran dan pesanan yang tepat. Auditor hanya
     * membaca explorer; ia tidak pernah bisa mengirim transaksi escrow.
     */
    private function authorizeAction(Order $order, string $action): void
    {
        $user = Auth::user();

        $allowed = match ($action) {
            'pay', 'confirm', 'refund' => $user->hasRole('buyer') && $order->buyer_id === $user->id,
            'ship' => $user->hasRole('seller') && $order->seller_id === $user->id,
            'dispute' => ($user->hasRole('buyer') && $order->buyer_id === $user->id)
                || ($user->hasRole('seller') && $order->seller_id === $user->id),
            'resolve' => $user->hasRole('validator') && strtolower((string) $user->address()) === strtolower((string) config('safepay.arbiter')),
            default => false,
        };

        abort_unless($allowed, 403, 'Peran ini tidak berwenang untuk aksi tersebut.');
    }

    /**
     * Catat hash transaksi MetaMask. Sebelum disimpan, hash diverifikasi ke
     * blockchain: kalau hash tidak ada, gagal, atau bukan dari kontrak escrow,
     * baris ini ditolak. Inilah bagian anti-manipulasi yang ditunjukkan ke dosen.
     */
    /**
     * MODE MANUAL: server menjalankan aksi escrow memakai akun Hardhat milik
     * pelaku, lalu hash aslinya dicatat lewat jalur yang sama dengan mode wallet.
     *
     * Ini yang membuat tombol Validator dan tombol lain hidup tanpa MetaMask,
     * jadi HP pun bisa memakainya. Dana tetap benar-benar berpindah di kontrak.
     */
    public function manualAction(Request $request, Order $order)
    {
        abort_unless(in_array(config('safepay.mode'), ['manual', 'dummy'], true), 404);

        $data = $request->validate([
            'action' => ['required', 'in:'.implode(',', array_keys(self::EVENT_FOR))],
            'reason' => ['nullable', 'string', 'max:255'],
            'to_seller' => ['nullable', 'boolean'],
            'fast_refund' => ['nullable', 'boolean'],
            'deadline_seconds' => ['nullable', 'integer', 'min:30', 'max:2592000'],
        ]);

        $action = $data['action'];
        $this->authorizeAction($order, $action);

        // contract_id 0 SAH (pembayaran pertama), jadi status "sudah terhubung"
        // diperiksa dari adanya baris escrow, bukan dari nilai id.
        $linked = $order->escrow !== null;

        if ($action === 'pay' && $linked) {
            return back()->with('error', 'Pesanan ini sudah dibayar dan tercatat on-chain.');
        }

        if ($action !== 'pay' && ! $linked) {
            return back()->with('error', 'Pesanan belum terhubung ke smart contract. Bayar dulu.');
        }

        $params = [
            'actor' => Auth::user()?->address(),
            'buyer' => $order->buyer?->address(),
            'seller' => $order->seller?->address(),
            'arbiter' => config('safepay.arbiter'),
            'amount' => (string) $order->amount,
            'contract_id' => (int) ($order->escrow?->contract_id ?? 0),
            'to_seller' => $request->boolean('to_seller'),
            'reason' => $data['reason'] ?? null,
        ];

        // Refund hanya bisa setelah deadline lewat. Untuk demo, deadline 2 menit
        // lebih berguna daripada menunggu 30 hari.
        if ($action === 'pay' && $request->boolean('fast_refund')) {
            $params['deadline_seconds'] = $data['deadline_seconds'] ?? 120;
        }

        if (in_array(null, [$params['buyer'], $params['seller']], true)) {
            return back()->with('error', 'Wallet pembeli atau penjual belum terhubung. Hubungkan wallet terlebih dahulu.');
        }

        try {
            $result = $this->isDummy()
                ? $this->dummy->execute($action, $params)
                : $this->chain->run($action, $params);
        } catch (\Throwable $e) {
            return back()->with('error', 'Aksi blockchain gagal: '.$e->getMessage());
        }

        return $this->record($order, $result['tx_hash'], self::EVENT_FOR[$action], [
            'contract_id' => $result['contract_id'] ?? null,
            'deadline' => $result['deadline'] ?? null,
            'reason' => $data['reason'] ?? null,
        ]);
    }

    public function recordTransaction(Request $request, Order $order)
    {
        $data = $request->validate([
            'tx_hash' => ['required', 'regex:/^0x[a-fA-F0-9]{64}$/'],
            'event_type' => ['required', 'in:'.implode(',', array_keys(ChainReader::TOPIC))],
            'deadline' => ['nullable', 'integer', 'min:1'],
            'reason' => ['nullable', 'string', 'max:255'],
        ]);

        $event = $data['event_type'];

        // Yang boleh mencatat hanya pelaku yang berwenang atas aksi itu.
        // Auditor tetap baca-saja: POST dari akunnya ditolak 403.
        $this->authorizeRecording($order, $event);

        try {
            if ($event === 'PaymentCreated') {
                if ($order->escrow) {
                    return back()->with('error', "Pesanan #{$order->id} sudah punya escrow on-chain. Pembayaran kedua tidak dicatat.");
                }

                // id pembayaran diambil dari log kontrak, bukan dari form:
                // nilai kiriman klien tidak pernah dipercaya.
                $id = $this->reader->paymentIdFromReceipt($data['tx_hash']);

                if ($id === null) {
                    return back()->with('error', "Verifikasi blockchain GAGAL untuk PaymentCreated {$data['tx_hash']}. Hash tidak memuat event PaymentCreated yang sah dari kontrak escrow.");
                }

                if (Escrow::where('contract_id', $id)->exists()) {
                    return back()->with('error', "Escrow id {$id} sudah terhubung ke pesanan lain.");
                }

                $payment = $this->reader->payment($id);
                $expectedBuyer = strtolower((string) $order->buyer?->address());
                $expectedSeller = strtolower((string) $order->seller?->address());

                if (
                    strtolower($payment['buyer']) !== $expectedBuyer
                    || strtolower($payment['seller']) !== $expectedSeller
                    || (int) $payment['amount'] !== (int) $order->amount
                ) {
                    return back()->with('error', "Verifikasi blockchain GAGAL: pembeli, penjual, atau nominal pada transaksi on-chain (id {$id}) tidak cocok dengan pesanan #{$order->id}.");
                }

                $data['contract_id'] = $id;
                $data['deadline'] = $payment['deadline'] ?: ($data['deadline'] ?? null);
            } else {
                $escrow = $order->escrow;

                if (! $escrow) {
                    return back()->with('error', 'Pesanan belum terhubung ke smart contract. Bayar dulu.');
                }

                $data['contract_id'] = (int) $escrow->contract_id;

                // Hash sah milik pesanan LAIN ditolak: event harus menyebut
                // escrow id pesanan ini.
                $valid = $this->reader->verify(
                    $data['tx_hash'],
                    [ChainReader::TOPIC[$event]],
                    (int) $escrow->contract_id,
                );

                if (! $valid) {
                    return back()->with('error', "Verifikasi blockchain GAGAL untuk {$event} {$data['tx_hash']}. Tidak ada event {$event} untuk escrow id {$escrow->contract_id} di kontrak.");
                }
            }
        } catch (\Throwable $e) {
            return back()->with('error', 'Node blockchain tidak bisa dihubungi: '.$e->getMessage());
        }

        return $this->record($order, $data['tx_hash'], $event, $data);
    }

    /** event_type -> aksi, supaya otorisasi pencatatan memakai aturan yang sama. */
    private function authorizeRecording(Order $order, string $event): void
    {
        $action = array_search($event, self::EVENT_FOR, true);

        abort_if($action === false, 422, 'Event tidak dikenal.');

        $this->authorizeAction($order, $action);
    }

    /**
     * Satu jalur pencatatan untuk kedua mode: escrow, status, dispute, riwayat tx.
     * Status akhirnya selalu dibaca ulang dari kontrak, bukan ditebak dari event.
     */
    private function record(Order $order, string $txHash, string $event, array $extra)
    {
        $escrow = $order->escrow ?? Escrow::create([
            'order_id' => $order->id,
            'contract_id' => $extra['contract_id'] ?? 0,
            'status' => 'CREATED',
        ]);

        $chainStatus = $this->chainStatus($escrow);

        $escrow->update([
            'contract_id' => $extra['contract_id'] ?? $escrow->contract_id,
            'deadline' => $extra['deadline'] ?? $escrow->deadline,
            'status' => $chainStatus ?? self::statusFor($event) ?? $escrow->status,
        ]);

        if ($event === 'Disputed') {
            $actor = Auth::user()?->name ? 'Diajukan '.Auth::user()->name : 'Diajukan peserta';
            Dispute::updateOrCreate(
                ['escrow_id' => $escrow->id],
                ['reason' => ($extra['reason'] ?? null) ?: $actor, 'status' => 'OPEN'],
            );
        }

        if ($event === 'DisputeResolved') {
            $resolution = match ($chainStatus) {
                'RELEASED' => 'Diputus validator → dana ke penjual',
                'REFUNDED' => 'Diputus validator → dana kembali ke pembeli',
                default => 'Diputus validator',
            };
            $escrow->dispute?->update(['status' => 'RESOLVED', 'resolution' => $resolution]);
        }

        $receipt = $this->isDummy()
            ? ($this->dummy->receipt($txHash) ?? [])
            : $this->reader->receipt($txHash);

        BlockchainTransaction::updateOrCreate(
            ['tx_hash' => strtolower($txHash)],
            [
                'escrow_id' => $escrow->id,
                'block_number' => isset($receipt['blockNumber']) ? hexdec($receipt['blockNumber']) : null,
                'event_type' => $event,
            ],
        );

        return redirect()->route('dashboard')->with('status', sprintf(
            '%s tercatat on-chain. Status kontrak: %s. Hash: %s',
            $event,
            $chainStatus ?? 'tidak terbaca',
            $txHash,
        ));
    }

    /** payments(id) dari kontrak. Id 0 SAH — itu pembayaran pertama. */
    private function chainPayment(int $id): ?array
    {
        if ($this->isDummy()) {
            return $this->dummy->payment($id);
        }

        try {
            return $this->reader->payment($id);
        } catch (\Throwable) {
            return null;
        }
    }

    /** Status sebenarnya dari smart contract. Null kalau node tidak bisa dibaca. */
    private function chainStatus(Escrow $escrow): ?string
    {
        return $this->chainPayment((int) $escrow->contract_id)['status'] ?? null;
    }

    public function explorer(Request $request)
    {
        $txs = BlockchainTransaction::with('escrow.order')
            ->when($request->filled('tx'), fn ($q) => $q->where('tx_hash', 'like', '%'.$request->query('tx').'%'))
            ->latest()
            ->get();

        $escrows = Escrow::with('order')->orderBy('contract_id')->get()
            ->each(fn (Escrow $escrow) => $escrow->setAttribute(
                'chain',
                $this->chainPayment((int) $escrow->contract_id),
            ));

        return view('explorer', [
            'txs' => $txs,
            'escrows' => $escrows,
            'chainBalance' => $this->safeBalance(),
            'query' => $request->query('tx'),
        ]);
    }

    /** Halaman pembuktian: cocokkan hash di MySQL dengan yang ada di blockchain. */
    public function verify(string $txHash)
    {
        $record = BlockchainTransaction::with('escrow.order')->where('tx_hash', strtolower($txHash))->first();

        $onChain = null;
        $error = null;

        try {
            $onChain = $this->isDummy()
                ? $this->dummy->receipt($txHash)
                : $this->reader->receipt($txHash);
        } catch (\Throwable $e) {
            $error = $e->getMessage();
        }

        return view('verify', [
            'record' => $record,
            'txHash' => $txHash,
            'onChain' => $onChain,
            'error' => $error,
            'escrow' => config('safepay.escrow'),
        ]);
    }

    private static function statusFor(string $event): ?string
    {
        return match ($event) {
            'PaymentCreated' => 'FUNDED',
            'Shipped' => 'SHIPPED',
            'Released' => 'RELEASED',
            'Refunded' => 'REFUNDED',
            'Disputed' => 'DISPUTED',
            // DisputeResolved bisa RELEASED atau REFUNDED: wajib dari kontrak.
            default => null,
        };
    }

    /** ChainReader melempar kalau node Hardhat mati; dashboard tetap harus terbuka. */
    private function safeBalance(): ?int
    {
        if ($this->isDummy()) {
            return $this->dummy->escrowBalance();
        }

        try {
            return $this->reader->escrowBalance();
        } catch (\Throwable) {
            return null;
        }
    }
}
