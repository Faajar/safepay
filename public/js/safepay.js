/* Satu-satunya jalur tulis ke blockchain: MetaMask tanda tangan di browser,
   hash-nya dikirim ke Laravel untuk diverifikasi. Server tidak pernah pegang private key. */
(function () {
  const cfg = window.SAFEPAY;
  let provider, signer, escrow, token, abi = {};

  const csrf = () => document.querySelector('meta[name=csrf-token]').content;
  const addr = (a) => a ? a.slice(0, 10) + "…" + a.slice(-6) : "";
  const say = (msg) => {
    const el = document.getElementById("flash");
    if (el) { el.textContent = msg; el.className = "flash ok"; el.style.display = ""; }
  };

  const alert2 = (msg) => {
    const el = document.getElementById("flash");
    if (el) { el.textContent = msg; el.className = "flash err"; el.style.display = ""; }
    else alert(msg);
  };

  function isUnrecognizedChainError(e) {
    const codes = [e?.code, e?.error?.code, e?.info?.error?.code, e?.data?.originalError?.code];
    if (codes.some((c) => c === 4902 || String(c) === "4902")) return true;
    const msg = String(e?.message || e?.shortMessage || "").toLowerCase();
    return msg.includes("4902") || msg.includes("unrecognized chain");
  }

  async function ensureChain() {
    const hex = cfg.chainHex;
    try {
      await window.ethereum.request({
        method: "wallet_switchEthereumChain",
        params: [{ chainId: hex }],
      });
    } catch (e) {
      // 4902 = jaringan belum dikenal MetaMask -> daftarkan jaringan Hardhat server.
      if (isUnrecognizedChainError(e)) {
        await window.ethereum.request({
          method: "wallet_addEthereumChain",
          params: [{
            chainId: hex,
            chainName: "SafePay Hardhat Local",
            nativeCurrency: { name: "Ether", symbol: "ETH", decimals: 18 },
            rpcUrls: [cfg.rpc],
          }],
        });
      } else {
        throw e;
      }
    }
  }

  async function loadAbi() {
    if (abi.escrow) return abi;
    const [e, t] = await Promise.all([
      fetch("/abi/SafePayEscrow.json").then((r) => r.json()),
      fetch("/abi/MockIDR.json").then((r) => r.json()),
    ]);
    abi = { escrow: e, token: t };
    return abi;
  }

  async function connect(silent) {
    if (!window.ethereum) {
      if (!silent) alert2("MetaMask tidak ada. Pasang ekstensi MetaMask (atau buka lewat browser aplikasi MetaMask Mobile).");
      return;
    }

    const accounts = await window.ethereum.request({
      method: silent ? "eth_accounts" : "eth_requestAccounts",
    });
    if (!accounts || !accounts.length) return;

    await ensureChain();

    provider = new ethers.BrowserProvider(window.ethereum);
    signer = await provider.getSigner();
    await loadAbi();
    escrow = new ethers.Contract(cfg.escrow, abi.escrow, signer);
    token = new ethers.Contract(cfg.token, abi.token, signer);

    const me = await signer.getAddress();
    const expected = (cfg.expectedWallet || "").toLowerCase();
    const mismatch = expected && me.toLowerCase() !== expected;

    // Jangan timpa alamat wallet terdaftar milik akun demo dengan akun MetaMask acak.
    if (!expected) {
      const res = await fetch(cfg.routes.wallet, {
        method: "POST",
        headers: { "Content-Type": "application/json", "X-CSRF-TOKEN": csrf() },
        body: JSON.stringify({ wallet_address: me }),
      });
      if (res.ok) {
        window.location.reload();
        return;
      } else {
        const body = await res.json().catch(() => ({}));
        alert2(body.message || "Gagal menautkan wallet. Coba pilih akun lain di MetaMask.");
        return;
      }
    } else if (!mismatch) {
      document.querySelectorAll("[data-wallet]").forEach((el) => {
        el.className = "tag s3";
        el.textContent = "● Wallet: " + addr(me);
      });
    }

    await balances();

    if (mismatch) {
      alert2("Peringatan: MetaMask aktif (" + addr(me) + ") berbeda dengan wallet terdaftar akun ini (" + addr(cfg.expectedWallet) + "). Ganti akun di MetaMask atau klik Putuskan Wallet.");
    } else if (!silent) {
      say("Wallet tersambung: " + me);
    }
  }

  async function disconnectWallet() {
    if (!confirm("Putuskan wallet dari akun ini? Anda bisa menghubungkan wallet lain setelahnya.")) return;
    if (window.ethereum) {
      try {
        await window.ethereum.request({
          method: "wallet_revokePermissions",
          params: [{ eth_accounts: {} }],
        });
      } catch (_) {}
    }
    const form = document.getElementById("disconnect-wallet-form");
    if (form) form.submit();
  }

  async function balances() {
    if (!token || !signer) return;
    const me = await signer.getAddress();
    const expected = (cfg.expectedWallet || "").toLowerCase();
    // Jika MetaMask sedang berada di akun lain, tetap tampilkan saldo milik akun login agar tidak membingungkan.
    const holder = expected || me;
    const [mine, held] = await Promise.all([token.balanceOf(holder), token.balanceOf(cfg.escrow)]);
    const fmt = (v) => Number(v).toLocaleString("id-ID") + " USDT";
    document.querySelectorAll("[data-bal=mine]").forEach((el) => { el.textContent = fmt(mine); });
    document.querySelectorAll("[data-bal=escrow]").forEach((el) => { el.textContent = fmt(held); });
  }

  // Kirim hash ke Laravel lewat form asli supaya pesan hasil verifikasi tampil sebagai flash.
  function report(orderId, event, hash, extra) {
    const form = document.createElement("form");
    form.method = "POST";
    form.action = cfg.routes.tx.replace("__ID__", orderId);
    const fields = Object.assign({ _token: csrf(), tx_hash: hash, event_type: event }, extra || {});
    for (const [k, v] of Object.entries(fields)) {
      const i = document.createElement("input");
      i.type = "hidden"; i.name = k; i.value = v;
      form.appendChild(i);
    }
    document.body.appendChild(form);
    form.submit();
  }

  async function run(btn) {
    if (!signer) await connect(false);
    if (!signer) return;

    const me = (await signer.getAddress()).toLowerCase();
    const expected = (cfg.expectedWallet || "").toLowerCase();
    if (expected && me !== expected) {
      return alert2("Akun MetaMask aktif (" + addr(me) + ") tidak cocok dengan wallet akun login ini (" + addr(cfg.expectedWallet) + "). Ganti akun di MetaMask dulu.");
    }

    const label = btn.textContent;
    btn.disabled = true;
    btn.textContent = "Cek MetaMask…";

    const orderId = btn.dataset.order;
    const id = Number(btn.dataset.contract);
    const amount = BigInt(btn.dataset.amount || 0);
    const deadline = BigInt(btn.dataset.deadline || 0);

    try {
      switch (btn.dataset.act) {
        case "pay": {
          // approve wajib lebih dulu: kontrak menarik dana via transferFrom.
          btn.textContent = "1/2 Approve USDT…";
          await (await token.approve(cfg.escrow, amount)).wait();
          btn.textContent = "2/2 Kunci dana di escrow…";
          const tx = await escrow.createPayment(btn.dataset.seller, amount, deadline);
          await tx.wait();
          return report(orderId, "PaymentCreated", tx.hash, { contract_id: id, deadline: deadline.toString() });
        }
        case "ship": {
          const tx = await escrow.markShipped(id); await tx.wait();
          return report(orderId, "Shipped", tx.hash);
        }
        case "confirm": {
          const tx = await escrow.confirmReceived(id); await tx.wait();
          return report(orderId, "Released", tx.hash);
        }
        case "refund": {
          const tx = await escrow.refund(id); await tx.wait();
          return report(orderId, "Refunded", tx.hash);
        }
        case "dispute": {
          const reason = prompt("Alasan sengketa:", "Barang tidak sesuai deskripsi");
          if (!reason) throw new Error("dibatalkan");
          const tx = await escrow.raiseDispute(id, reason); await tx.wait();
          return report(orderId, "Disputed", tx.hash, { reason });
        }
        case "resolve": {
          const hasAttr = typeof btn.dataset.toSeller !== "undefined";
          const toSeller = hasAttr
            ? btn.dataset.toSeller === "1"
            : confirm("OK = dana ke PENJUAL\nCancel = dana kembali ke PEMBELI");
          if (hasAttr) {
            const ok = confirm(
              toSeller
                ? "Putuskan sengketa: kirim dana ke PENJUAL?"
                : "Putuskan sengketa: kembalikan dana ke PEMBELI?"
            );
            if (!ok) throw new Error("dibatalkan");
          }
          const tx = await escrow.resolveDispute(id, toSeller); await tx.wait();
          return report(orderId, "DisputeResolved", tx.hash);
        }
      }
    } catch (e) {
      alert2(e.shortMessage || e.reason || e.message || String(e));
      btn.disabled = false;
      btn.textContent = label;
    }
  }

  document.addEventListener("click", (ev) => {
    const btn = ev.target.closest("[data-act]");
    if (btn) { ev.preventDefault(); run(btn); }
    if (ev.target.closest("#connect")) { ev.preventDefault(); connect(false).catch((e) => alert2(e.shortMessage || e.message || String(e))); }
    if (ev.target.closest("#disconnect-wallet")) { ev.preventDefault(); disconnectWallet(); }
    if (ev.target.id === "refresh-bal") { ev.preventDefault(); balances(); }
  });

  // MetaMask ganti akun/jaringan di tengah demo: sambung ulang otomatis.
  window.ethereum?.on?.("accountsChanged", () => connect(true).catch(() => {}));
  window.ethereum?.on?.("chainChanged", () => connect(true).catch(() => {}));

  // Sambung diam-diam hanya jika MetaMask sudah pernah diizinkan pada situs ini.
  if (window.ethereum) connect(true).catch(() => {});
})();
