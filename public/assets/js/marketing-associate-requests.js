document.querySelectorAll("form[action='/api/marketing-associate/requests.php']").forEach((form) => {
  const projectSelect = form.querySelector("[data-request-project]");
  const plotSelect = form.querySelector("[data-request-plot]");
  const customerMode = form.querySelector("[data-customer-mode]");
  const newCustomerFields = form.querySelector("[data-new-customer-fields]");
  const existingCustomerField = form.querySelector("[data-existing-customer-field]");
  const existingCustomerSelect = form.querySelector("[data-existing-customer]");

  if (projectSelect && plotSelect) {
    const filterPlots = () => {
      const placeholder = plotSelect.querySelector("[data-plot-placeholder]");
      let firstAvailable = null;
      Array.from(plotSelect.options).forEach((option) => {
        const isPlaceholder = option === placeholder;
        const visible = isPlaceholder || option.dataset.projectId === projectSelect.value;
        option.hidden = !visible;
        option.disabled = !visible;
        if (visible && !isPlaceholder && firstAvailable === null) firstAvailable = option;
      });

      const selected = plotSelect.selectedOptions[0];
      if (!selected || selected.disabled || (placeholder && selected === placeholder && firstAvailable)) {
        if (firstAvailable) firstAvailable.selected = true;
        else if (placeholder) placeholder.selected = true;
      }
    };

    projectSelect.addEventListener("change", filterPlots);
    filterPlots();
  }

  if (customerMode && newCustomerFields && existingCustomerField && existingCustomerSelect) {
    const toggleCustomerFields = () => {
      const isExisting = customerMode.value === "existing";
      newCustomerFields.hidden = isExisting;
      existingCustomerField.hidden = !isExisting;
      newCustomerFields.querySelectorAll("[name='customer_name'], [name='customer_phone']").forEach((input) => {
        input.required = !isExisting;
      });
      existingCustomerSelect.required = isExisting;
    };

    customerMode.addEventListener("change", toggleCustomerFields);
    toggleCustomerFields();
  }
});
