/* SafePay Dummy Wallet UI: modal konfirmasi tanda tangan & manajemen wallet simulasi (tanpa MetaMask). */
(function () {
  const cfg = window.SAFEPAY || {};
  const csrf = () => document.querySelector('meta[name="csrf-token"]')?.content || "";
  const shortAddr = (a) => (a ? a.slice(0, 8) + "…" + a.slice(-6) : "—");

  const ACTION_TITLES = {
    pay: "Kunci Dana ke Smart Contract Escrow",
    ship: "Tandai Barang Dikirim (On-Chain)",
    confirm: "Konfirmasi Diterima & Lepaskan Dana",
    refund: "Batalkan & Refund Dana Escrow",
    dispute: "Ajukan Sengketa Transaksi",
    resolve: "Putuskan Penyelesaian Sengketa",
  };

  let pendingForm = null;

  function randomAddress() {
    const bytes = new Uint8Array(20);
    crypto.getRandomValues(bytes);
    return "0x" + Array.from(bytes, (b) => b.toString(16).padStart(2, "0")).join("");
  }

  function showModal(id) {
    const el = document.getElementById(id);
    if (el) el.classList.add("open");
  }

  function hideModal(id) {
    const el = document.getElementById(id);
    if (el) el.classList.remove("open");
  }

  function flashError(msg) {
    const el = document.getElementById("flash");
    if (el) {
      el.textContent = msg;
      el.className = "flash err";
      el.style.display = "";
      el.scrollIntoView({ behavior: "smooth", block: "nearest" });
    } else {
      alert(msg);
    }
  }

  async function bindDummyAddress(address) {
    const res = await fetch(cfg.routes.wallet, {
      method: "POST",
      headers: {
        "Content-Type": "application/json",
        Accept: "application/json",
        "X-CSRF-TOKEN": csrf(),
      },
      body: JSON.stringify({ wallet_address: address }),
    });

    if (res.ok) {
      window.location.reload();
      return;
    }

    const body = await res.json().catch(() => ({}));
    hideModal("dummy-connect-modal");
    flashError(body.message || "Gagal menghubungkan wallet dummy. Coba buat wallet baru.");
  }

  function openTxConfirm(form) {
    if (!cfg.expectedWallet) {
      showModal("dummy-connect-modal");
      return;
    }

    pendingForm = form;
    const act = form.dataset.act || "";
    const product = form.dataset.product || "Pesanan";
    const amount = Number(form.dataset.amount || 0).toLocaleString("id-ID");

    document.getElementById("dw-tx-title").textContent = ACTION_TITLES[act] || form.dataset.label || "Konfirmasi Transaksi";
    document.getElementById("dw-tx-from").textContent = shortAddr(cfg.expectedWallet);
    document.getElementById("dw-tx-to").textContent = shortAddr(cfg.escrow || "0x2279B7A0a67DB372996a5FaB50D91eAA73d2eBe6");
    document.getElementById("dw-tx-item").textContent = product;
    document.getElementById("dw-tx-amount").textContent = amount + " USDT";

    const reasonWrap = document.getElementById("dw-reason-wrap");
    const reasonInput = document.getElementById("dw-reason-input");
    if (act === "dispute") {
      reasonWrap.style.display = "";
      reasonInput.value = form.querySelector('input[name="reason"]')?.value || "Barang tidak sesuai deskripsi";
    } else {
      reasonWrap.style.display = "none";
    }

    const confirmBtn = document.getElementById("dw-tx-confirm");
    confirmBtn.disabled = false;
    confirmBtn.textContent = "Konfirmasi & Tanda Tangani";

    showModal("dummy-tx-modal");
  }

  document.addEventListener("submit", (ev) => {
    const form = ev.target.closest("form.dummy-action-form");
    if (!form) return;
    if (form.dataset.confirmed === "1") return;
    ev.preventDefault();
    openTxConfirm(form);
  });

  document.addEventListener("click", (ev) => {
    if (ev.target.closest("#connect-dummy")) {
      ev.preventDefault();
      showModal("dummy-connect-modal");
      return;
    }

    if (ev.target.closest("#dw-gen-wallet")) {
      ev.preventDefault();
      const btn = ev.target.closest("#dw-gen-wallet");
      btn.disabled = true;
      btn.textContent = "Menghubungkan…";
      bindDummyAddress(randomAddress()).catch((e) => {
        btn.disabled = false;
        btn.textContent = "Buat & Hubungkan Wallet Dummy";
        flashError(e.message || String(e));
      });
      return;
    }

    const presetBtn = ev.target.closest("[data-dummy-preset]");
    if (presetBtn) {
      ev.preventDefault();
      presetBtn.disabled = true;
      bindDummyAddress(presetBtn.dataset.dummyPreset).catch((e) => {
        presetBtn.disabled = false;
        flashError(e.message || String(e));
      });
      return;
    }

    if (ev.target.closest("#disconnect-wallet")) {
      ev.preventDefault();
      if (!confirm("Putuskan wallet dummy dari akun ini? Anda bisa membuat atau memilih wallet baru setelahnya.")) return;
      document.getElementById("disconnect-wallet-form")?.submit();
      return;
    }

    if (ev.target.closest("#dw-tx-confirm") && pendingForm) {
      ev.preventDefault();
      const btn = ev.target.closest("#dw-tx-confirm");
      if (pendingForm.dataset.act === "dispute") {
        const val = document.getElementById("dw-reason-input")?.value?.trim();
        if (!val) {
          alert("Masukkan alasan sengketa terlebih dahulu.");
          return;
        }
        let inp = pendingForm.querySelector('input[name="reason"]');
        if (!inp) {
          inp = document.createElement("input");
          inp.type = "hidden";
          inp.name = "reason";
          pendingForm.appendChild(inp);
        }
        inp.value = val;
      }

      btn.disabled = true;
      btn.textContent = "Menandatangani transaksi…";
      pendingForm.dataset.confirmed = "1";
      pendingForm.submit();
      return;
    }

    const closeTarget = ev.target.closest("[data-close-modal]");
    if (closeTarget) {
      ev.preventDefault();
      hideModal(closeTarget.dataset.closeModal);
      pendingForm = null;
      return;
    }

    if (ev.target.classList.contains("modal-bg")) {
      ev.target.classList.remove("open");
      pendingForm = null;
    }
  });
})();
