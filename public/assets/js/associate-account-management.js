const accountStatus = (form, message, value) => {
  const output = form.querySelector("[data-form-message]") || message;
  if (output) output.textContent = value;
};

document.querySelectorAll("form[data-associate-management-form]").forEach((form) => {
  form.addEventListener("submit", async (event) => {
    event.preventDefault();
    const message = form.querySelector("[data-form-message]");
    const button = form.querySelector("button[type='submit']");
    const confirmation = form.dataset.confirm;
    if (confirmation && !window.confirm(confirmation)) return;
    const statusSelect = form.querySelector("[name='account_status']");
    if (statusSelect && statusSelect.value !== form.dataset.currentStatus
      && !window.confirm(`Change this associate account status to ${statusSelect.value}?`)) return;
    if (button) button.disabled = true;
    accountStatus(form, null, "Saving...");

    try {
      const response = await fetch(form.action, {
        method: "POST",
        body: new FormData(form),
        headers: { Accept: "application/json" }
      });
      const result = await response.json();
      accountStatus(form, null, result.message || "Request complete.");
      if (response.ok && result.success) {
        const action = form.querySelector("[name='action']")?.value;
        if (action === "review_reset_request" || action === "complete_reset_request") {
          const record = form.closest("details");
          const status = record?.querySelector("summary .associate-status");
          if (status) {
            status.textContent = action === "complete_reset_request"
              ? "Completed"
              : (form.querySelector("[name='decision']")?.value === "approve" ? "Approved" : "Rejected");
          }
          if (action === "complete_reset_request") {
            form.querySelectorAll("button").forEach((control) => { control.disabled = true; });
            const associateId = form.querySelector("[name='associate_id']")?.value;
            const accountRecord = associateId
              ? document.querySelector(`[data-associate-record="${associateId}"]`)
              : record;
            const date = accountRecord?.querySelector("[data-last-password-reset]");
            const resetBy = accountRecord?.querySelector("[data-password-reset-by]");
            const mustChange = accountRecord?.querySelector("[data-must-change-password]");
            if (date) date.textContent = "Just now (UTC)";
            if (resetBy) resetBy.textContent = form.dataset.adminName || "Administrator";
            if (mustChange) mustChange.textContent = "Yes";
          } else {
            window.location.reload();
          }
        } else if (action === "reset_password") {
          const record = form.closest("details");
          const date = record?.querySelector("[data-last-password-reset]");
          const resetBy = record?.querySelector("[data-password-reset-by]");
          const mustChange = record?.querySelector("[data-must-change-password]");
          if (date) date.textContent = "Just now (UTC)";
          if (resetBy) resetBy.textContent = form.dataset.adminName || "Administrator";
          if (mustChange) mustChange.textContent = "Yes";
        } else if (action === "create_account") {
          accountStatus(form, message, `${result.message} The generated password remains visible above; refresh the page to update the associate list.`);
        } else if (action === "update_account") {
          window.location.reload();
        }
      }
    } catch {
      accountStatus(form, message, "Request could not be completed. Please try again.");
    } finally {
      if (button) button.disabled = false;
    }
  });
});

document.querySelectorAll("[data-associate-designation]").forEach((designation) => {
  const form = designation.closest("form");
  const manager = form?.querySelector("[data-associate-manager]");
  if (!manager) return;
  const refreshManagers = () => {
    const employeeLevel = Number(designation.selectedOptions[0]?.dataset.level || 0);
    const requiredLevel = employeeLevel + 1;
    let available = false;
    Array.from(manager.options).forEach((option) => {
      if (!option.value) return;
      const eligible = employeeLevel > 0 && employeeLevel < 5
        && Number(option.dataset.level) === requiredLevel;
      option.hidden = !eligible;
      option.disabled = !eligible;
      if (eligible) available = true;
      if (!eligible && option.selected) manager.value = "";
    });
    manager.disabled = employeeLevel === 0 || employeeLevel === 5 || !available;
    manager.required = employeeLevel > 0 && employeeLevel < 5 && available;
  };
  designation.addEventListener("change", refreshManagers);
  refreshManagers();
});

document.querySelectorAll("[data-copy-value]").forEach((button) => {
  button.addEventListener("click", async () => {
    const value = button.dataset.copyValue || "";
    if (value === "") return;
    try {
      await navigator.clipboard.writeText(value);
      button.textContent = "Copied";
      window.setTimeout(() => { button.textContent = "Copy Login ID"; }, 1500);
    } catch {
      button.textContent = value;
    }
  });
});
