(() => {
  const parse = (value, quantity = false) => {
    const text = String(value ?? "").trim();
    if (!text) return 0;
    const pattern = quantity ? /^\d+$/ : /^(?:Rp\.?\s*)?(?:\d+|[1-9]\d{0,2}(?:\.\d{3})+)$/i;
    if (!pattern.test(text)) return null;
    const number = Number(text.replace(/^Rp\.?\s*/i, "").replaceAll(".", ""));
    return Number.isSafeInteger(number) ? number : null;
  };
  window.noteInteger = (value) => parse(value) ?? 0;

  // Inspect the original text before automatic thousands formatting or draft sync.
  document.addEventListener("input", (event) => {
    const input = event.target;
    if (!(input instanceof HTMLInputElement) || !input.closest("#cashier-note-workspace-form, #note-payment-form")) return;
    if (!input.matches("[data-money-display], [data-qty-input], #workspace-simple-partial-amount, #inline_payment_amount_paid_display, #detail_payment_amount_paid_display, #inline_payment_amount_received_display")) return;
    const quantity = input.matches("[data-qty-input]");
    // Adding a digit to a previously formatted value changes the grouping.
    if (!quantity && event.inputType === "insertText" && /^\d$/.test(event.data ?? "") && /^[\d.]+$/.test(input.value)) {
      input.value = input.value.replaceAll(".", "");
    }
    const invalid = parse(input.value, quantity) === null;
    input.setCustomValidity(invalid ? "Masukkan bilangan bulat tanpa tanda negatif atau desimal." : "");
    if (invalid) {
      input.value = "";
      const raw = input.closest("[data-money-input-group]")?.querySelector("[data-money-raw]");
      if (raw) raw.value = "";
      input.reportValidity();
    }
  }, true);
})();
