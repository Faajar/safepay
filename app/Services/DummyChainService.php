<?php

namespace App\Services;

use App\Models\Wallet;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Simulasi smart contract & ledger on-chain 100% di server (mode 'dummy').
 * Memungkinkan demo penuh di Vercel tanpa MetaMask asli dan tanpa node Hardhat lokal,
 * dengan aturan state machine yang sama persis seperti SafePayEscrow.sol.
 */
class DummyChainService
{
    private const DEFAULT_DEADLINE = 30 * 86400;

    private const GAS_FOR = [
        'pay' => 148210,
        'ship' => 46120,
        'confirm' => 58340,
        'refund' => 54190,
        'dispute' => 51800,
        'resolve' => 62450,
    ];

    private const EVENT_FOR = [
        'pay' => 'PaymentCreated',
        'ship' => 'Shipped',
        'confirm' => 'Released',
        'refund' => 'Refunded',
        'dispute' => 'Disputed',
        'resolve' => 'DisputeResolved',
    ];

    public function tokenBalance(string $holder): int
    {
        $wallet = Wallet::where('wallet_address', strtolower($holder))->first();

        return $wallet ? (int) $wallet->balance : 0;
    }

    public function escrowBalance(): int
    {
        return (int) DB::table('simulated_escrows')
            ->whereIn('status', ['FUNDED', 'SHIPPED', 'DISPUTED'])
            ->sum('amount');
    }

    public function payment(int $contractId): ?array
    {
        $row = DB::table('simulated_escrows')->where('contract_id', $contractId)->first();

        if (! $row) {
            return null;
        }

        return [
            'buyer' => $row->buyer,
            'seller' => $row->seller,
            'amount' => (int) $row->amount,
            'status' => $row->status,
            'deadline' => (int) $row->deadline,
        ];
    }

    public function receipt(string $txHash): ?array
    {
        $row = DB::table('simulated_receipts')->where('tx_hash', strtolower($txHash))->first();

        if (! $row) {
            return null;
        }

        return [
            'transactionHash' => $row->tx_hash,
            'status' => $row->status,
            'blockNumber' => '0x'.dechex((int) $row->block_number),
            'from' => $row->from_address,
            'to' => $row->to_address,
            'gasUsed' => '0x'.dechex((int) $row->gas_used),
            'logs' => [
                [
                    'address' => $row->to_address,
                    'topics' => [
                        ChainReader::TOPIC[$row->event_type] ?? '0x',
                        '0x'.str_pad(dechex((int) $row->contract_id), 64, '0', STR_PAD_LEFT),
                    ],
                ],
            ],
        ];
    }

    public function topUp(string $holder, int $amount = 1000): int
    {
        $wallet = Wallet::where('wallet_address', strtolower($holder))->firstOrFail();
        $wallet->increment('balance', $amount);

        return (int) $wallet->fresh()->balance;
    }

    public function execute(string $action, array $params): array
    {
        if (! isset(self::EVENT_FOR[$action])) {
            throw new RuntimeException("Aksi tidak dikenal: {$action}");
        }

        return DB::transaction(function () use ($action, $params) {
            $escrowAddr = strtolower((string) config('safepay.escrow') ?: '0x2279b7a0a67db372996a5fab50d91eaa73d2ebe6');
            $actor = strtolower((string) ($params['actor'] ?? ''));
            $now = now();
            $deadline = time() + (int) ($params['deadline_seconds'] ?? self::DEFAULT_DEADLINE);

            if ($action === 'pay') {
                $buyerAddr = strtolower((string) ($params['buyer'] ?? ''));
                $sellerAddr = strtolower((string) ($params['seller'] ?? ''));
                $amount = (int) ($params['amount'] ?? 0);

                if (! $buyerAddr || ! $sellerAddr || $buyerAddr === $sellerAddr) {
                    throw new RuntimeException('Alamat wallet pembeli/penjual tidak valid.');
                }
                if ($amount <= 0) {
                    throw new RuntimeException('Nominal pembayaran harus lebih dari 0.');
                }

                $buyerWallet = Wallet::where('wallet_address', $buyerAddr)->lockForUpdate()->first();
                if (! $buyerWallet || (int) $buyerWallet->balance < $amount) {
                    throw new RuntimeException('Saldo USDT di dummy wallet tidak mencukupi. Gunakan tombol +1.000 USDT.');
                }

                $buyerWallet->decrement('balance', $amount);

                $maxId = DB::table('simulated_escrows')->max('contract_id');
                $contractId = $maxId === null ? 0 : ((int) $maxId + 1);

                DB::table('simulated_escrows')->insert([
                    'contract_id' => $contractId,
                    'buyer' => $buyerAddr,
                    'seller' => $sellerAddr,
                    'amount' => $amount,
                    'status' => 'FUNDED',
                    'deadline' => $deadline,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);

                $txHash = $this->recordReceipt($action, $contractId, $buyerAddr, $escrowAddr, [
                    'buyer' => $buyerAddr,
                    'seller' => $sellerAddr,
                    'amount' => $amount,
                ]);

                return [
                    'tx_hash' => $txHash,
                    'contract_id' => $contractId,
                    'deadline' => $deadline,
                ];
            }

            $contractId = (int) ($params['contract_id'] ?? -1);
            $row = DB::table('simulated_escrows')->where('contract_id', $contractId)->lockForUpdate()->first();

            if (! $row) {
                throw new RuntimeException("Escrow #{$contractId} tidak ditemukan di ledger simulasi.");
            }

            if ($action === 'ship') {
                if ($actor !== $row->seller) {
                    throw new RuntimeException('Hanya penjual yang dapat menandai pengiriman.');
                }
                if ($row->status !== 'FUNDED') {
                    throw new RuntimeException('Status escrow harus FUNDED untuk dikirim.');
                }
                DB::table('simulated_escrows')->where('id', $row->id)->update([
                    'status' => 'SHIPPED',
                    'updated_at' => $now,
                ]);
            } elseif ($action === 'confirm') {
                if ($actor !== $row->buyer) {
                    throw new RuntimeException('Hanya pembeli yang dapat mengonfirmasi penerimaan.');
                }
                if ($row->status !== 'SHIPPED') {
                    throw new RuntimeException('Barang belum ditandai dikirim oleh penjual.');
                }
                DB::table('simulated_escrows')->where('id', $row->id)->update([
                    'status' => 'RELEASED',
                    'updated_at' => $now,
                ]);
                Wallet::where('wallet_address', $row->seller)->increment('balance', (int) $row->amount);
            } elseif ($action === 'refund') {
                if ($actor !== $row->buyer) {
                    throw new RuntimeException('Hanya pembeli yang dapat meminta refund.');
                }
                $canRefund = $row->status === 'FUNDED'
                    || ($row->status === 'SHIPPED' && time() > (int) $row->deadline);
                if (! $canRefund) {
                    throw new RuntimeException('Refund setelah barang dikirim hanya bisa setelah melewati deadline.');
                }
                DB::table('simulated_escrows')->where('id', $row->id)->update([
                    'status' => 'REFUNDED',
                    'updated_at' => $now,
                ]);
                Wallet::where('wallet_address', $row->buyer)->increment('balance', (int) $row->amount);
            } elseif ($action === 'dispute') {
                if ($actor !== $row->buyer && $actor !== $row->seller) {
                    throw new RuntimeException('Hanya pembeli atau penjual yang dapat mengajukan sengketa.');
                }
                if (! in_array($row->status, ['FUNDED', 'SHIPPED'], true)) {
                    throw new RuntimeException('Sengketa hanya bisa diajukan saat status FUNDED atau SHIPPED.');
                }
                DB::table('simulated_escrows')->where('id', $row->id)->update([
                    'status' => 'DISPUTED',
                    'updated_at' => $now,
                ]);
            } elseif ($action === 'resolve') {
                $arbiter = strtolower((string) config('safepay.arbiter'));
                if ($arbiter && $actor !== $arbiter) {
                    throw new RuntimeException('Hanya validator/arbiter yang berwenang memutus sengketa.');
                }
                if ($row->status !== 'DISPUTED') {
                    throw new RuntimeException('Escrow tidak sedang dalam status DISPUTED.');
                }
                $toSeller = (bool) ($params['to_seller'] ?? false);
                $newStatus = $toSeller ? 'RELEASED' : 'REFUNDED';
                $recipient = $toSeller ? $row->seller : $row->buyer;

                DB::table('simulated_escrows')->where('id', $row->id)->update([
                    'status' => $newStatus,
                    'updated_at' => $now,
                ]);
                Wallet::where('wallet_address', $recipient)->increment('balance', (int) $row->amount);
            }

            $txHash = $this->recordReceipt($action, $contractId, $actor ?: $row->buyer, $escrowAddr, [
                'reason' => $params['reason'] ?? null,
                'to_seller' => $params['to_seller'] ?? null,
            ]);

            return [
                'tx_hash' => $txHash,
                'contract_id' => $contractId,
                'deadline' => (int) $row->deadline,
            ];
        });
    }

    private function recordReceipt(string $action, int $contractId, string $from, string $to, array $payload = []): string
    {
        $maxBlock = DB::table('simulated_receipts')->max('block_number');
        $blockNumber = $maxBlock === null ? 100 : ((int) $maxBlock + 1);
        $txHash = '0x'.bin2hex(random_bytes(32));

        DB::table('simulated_receipts')->insert([
            'tx_hash' => $txHash,
            'block_number' => $blockNumber,
            'from_address' => strtolower($from),
            'to_address' => strtolower($to),
            'gas_used' => self::GAS_FOR[$action] ?? 52000,
            'status' => '0x1',
            'event_type' => self::EVENT_FOR[$action],
            'contract_id' => $contractId,
            'payload' => json_encode($payload),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return $txHash;
    }
}
