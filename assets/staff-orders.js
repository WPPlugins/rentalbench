/* global wp */
(() => {
  const forms = document.querySelectorAll("[data-rentalbench-order-form], [data-rentalbench-inventory-form]");
  for (const form of forms) {
    const submit = form.querySelector("[type=submit]");
    form.addEventListener("submit", () => { submit.disabled = true; });
    window.addEventListener("pageshow", () => { submit.disabled = false; });
  }

  const form = document.querySelector("[data-rentalbench-order-form]");
  if (!form) return;

  const lines = form.querySelector("[data-rb-order-lines]");
  if (lines) {
    const template = form.querySelector("[data-rb-order-line-template]");
    const add = form.querySelector("[data-rb-order-add]");
    const updateQuotes = setupAvailability(form, lines);
    const updateRemoveButtons = () => {
      const buttons = lines.querySelectorAll("[data-rb-order-remove]");
      buttons.forEach((button) => { button.hidden = buttons.length === 1; });
    };

    add.hidden = false;
    add.addEventListener("click", () => {
      const line = template.content.cloneNode(true);
      const select = line.querySelector("select");
      lines.append(line);
      updateRemoveButtons();
      updateQuotes();
      select.focus();
    });
    lines.addEventListener("click", (event) => {
      const remove = event.target.closest("[data-rb-order-remove]");
      if (!remove || lines.children.length === 1) return;
      remove.closest("[data-rb-order-line]").remove();
      updateRemoveButtons();
      updateQuotes();
      add.focus();
    });
    updateRemoveButtons();

    const fulfillment = form.elements.fulfillment_type;
    const updateAddresses = () => {
      form.querySelectorAll("[data-rb-address]").forEach((group) => {
        group.hidden = group.dataset.rbAddress === "delivery" && fulfillment.value !== "delivery";
        group.disabled = group.hidden;
        const fields = group.querySelector("[data-rb-address-fields]");
        const saved = group.querySelector("select");
        fields.hidden = Boolean(saved?.value);
        fields.querySelectorAll("input").forEach((input) => {
          input.disabled = fields.hidden;
          input.required = !group.hidden && !fields.hidden && input.hasAttribute("data-rb-required-address-field");
        });
      });
    };
    form.addEventListener("change", updateAddresses);
    updateAddresses();
  }

  form.querySelectorAll("[data-rb-return-item]").forEach((item) => {
    const status = item.querySelector("select");
    const charge = item.querySelector("[data-rb-damage-charge]");
    const retained = item.querySelector("[data-rb-retained]");
    const reason = item.querySelector("[data-rb-retention-reason]");
    const updateCondition = () => {
      charge.disabled = !status.value || status.value === "returned";
      reason.required = Number(retained.value) > 0;
    };
    item.addEventListener("input", updateCondition);
    updateCondition();
  });

  function setupAvailability(orderForm, itemLines) {
    const check = orderForm.querySelector("[data-rb-order-check]");
    if (!check) return () => {};

    const { __, sprintf } = wp.i18n;
    const status = orderForm.querySelector("[data-rb-order-check-status]");
    const { starts_at: startsAt, ends_at: endsAt, location } = orderForm.elements;
    let activeRequest = null;
    let options = null;
    let money;

    const update = () => {
      const quantities = new Map();
      for (const row of itemLines.children) {
        const key = row.querySelector("select").value;
        const quantity = Number(row.querySelector("input[type=number]").value);
        quantities.set(key, (quantities.get(key) || 0) + quantity);
      }
      for (const row of itemLines.children) {
        const output = row.querySelector("[data-rb-order-line-quote]");
        const key = row.querySelector("select").value;
        const option = options?.get(key);
        output.hidden = !options || !key;
        if (output.hidden) continue;
        if (!option) {
          output.textContent = __("This selection is no longer available for an order.", "rentalbench");
          continue;
        }
        const available = option.available_count;
        const requested = quantities.get(key);
        const quantity = Number(row.querySelector("input[type=number]").value);
        const summary = requested > available
          /* translators: 1: available stock, 2: requested quantity across all matching lines. */
          ? sprintf(__("%1$d available for %2$d requested", "rentalbench"), available, requested)
          /* translators: %d is the number of items available. */
          : sprintf(__("%d available", "rentalbench"), available);
        const estimate = quantity * Number(option.unit_price);
        output.textContent = quantity > 0 && requested <= available && Number.isFinite(estimate)
          /* translators: 1: stock status, 2: estimated line charge in the location's currency. */
          ? sprintf(__("%1$s. Estimated line charge %2$s before tax and deposit.", "rentalbench"), summary, money.format(estimate))
          : summary;
      }
    };

    const showStatus = (message) => {
      status.hidden = !message;
      status.textContent = message;
    };
    const clear = () => {
      if (activeRequest || options) showStatus(__("Dates changed. Check availability again.", "rentalbench"));
      activeRequest?.abort();
      activeRequest = null;
      options = null;
      check.disabled = false;
      update();
    };

    check.hidden = false;
    startsAt.addEventListener("input", clear);
    endsAt.addEventListener("input", clear);
    itemLines.addEventListener("input", update);
    itemLines.addEventListener("change", update);
    check.addEventListener("click", async () => {
      if (!startsAt.reportValidity() || !endsAt.reportValidity()) return;
      if (startsAt.value >= endsAt.value) {
        showStatus(__("Choose a rental start and a later end.", "rentalbench"));
        return;
      }
      const request = new AbortController();
      activeRequest = request;
      options = null;
      update();
      check.disabled = true;
      showStatus(__("Checking availability…", "rentalbench"));
      try {
        const response = await fetch(check.dataset.rbOrderCheck, {
          method: "POST",
          mode: "same-origin",
          credentials: "same-origin",
          signal: request.signal,
          body: new URLSearchParams({
            action: check.dataset.action,
            _ajax_nonce: check.dataset.nonce,
            location: location.value,
            starts_at: startsAt.value,
            ends_at: endsAt.value,
          }),
        });
        const result = await response.json();
        if (activeRequest !== request) return;
        if (!response.ok || !result.success) {
          showStatus(result.data?.message || __("Availability could not be checked. Try again.", "rentalbench"));
          return;
        }
        money = new Intl.NumberFormat(undefined, { style: "currency", currency: result.data.currency });
        options = new Map(result.data.items.map((item) => [
          item.product_variant_id ? item.product_id + ":" + item.product_variant_id : item.product_id,
          item,
        ]));
        update();
        showStatus(__("Availability checked for these dates.", "rentalbench"));
      } catch {
        if (activeRequest === request) showStatus(__("Availability could not be checked. Try again.", "rentalbench"));
      } finally {
        if (activeRequest === request) {
          activeRequest = null;
          check.disabled = false;
        }
      }
    });
    return update;
  }
})();
