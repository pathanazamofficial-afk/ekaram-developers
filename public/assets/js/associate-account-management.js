const accountStatus = (form, message, value) => {
  const output = form.querySelector("[data-form-message]") || message;
  if (output) output.textContent = value;
};

const pendingAssociateForms = new WeakSet();
document.querySelectorAll("form[data-associate-management-form]").forEach((form) => {
  form.addEventListener("submit", async (event) => {
    event.preventDefault();
    if (pendingAssociateForms.has(form)) return;
    pendingAssociateForms.add(form);
    const message = form.querySelector("[data-form-message]");
    const button = event.submitter || form.querySelector("button[type='submit']");
    const buttonWasDisabled = button?.disabled;
    const action = form.querySelector("[name='action']")?.value;
    const login = form.querySelector("[name='login_id']");
    const confirmation = form.dataset.confirm
      || (action === "create_account" ? "Create this associate account?" : "")
      || (action === "update_account" && login && login.value !== login.defaultValue ? "Change this associate login ID?" : "");
    const statusSelect = form.querySelector("[name='account_status']");
    if (button) button.disabled = true;
    let completed = false;
    let navigating = false;
    try {
      if (confirmation && !await AdminDialogs.confirm("Please confirm", confirmation)) return;
      if (statusSelect && statusSelect.value !== form.dataset.currentStatus
        && !await AdminDialogs.confirm("Please confirm", `Change this associate account status to ${statusSelect.value}?`)) return;
      accountStatus(form, null, "Saving...");

      let response;
      let result;
      try {
        response = await fetch(form.getAttribute("action"), {
          method: "POST",
          body: new FormData(form),
          headers: { Accept: "application/json" }
        });
        result = await response.json();
      } catch {
        const text = "The result could not be confirmed. Check the current records before retrying.";
        accountStatus(form, message, text);
        await AdminDialogs.error("Unable to confirm the result", text);
        return;
      }
      const text = result.message || (response.ok && result.success ? "The operation completed." : "The operation could not be completed.");
      accountStatus(form, message, text);
      if (!response.ok || result.success !== true) {
        await AdminDialogs.error("Action not completed", text);
        return;
      }
      if (response.ok && result.success) {
        const titles = {
          create_account: "Associate account created",
          update_account: "Associate account updated",
          reset_password: "Associate password updated",
          review_reset_request: "Password reset request reviewed",
          complete_reset_request: "Password reset completed"
        };
        await AdminDialogs.success(titles[action] || "Associate account updated", text);
        if (action === "review_reset_request" || action === "complete_reset_request") {
          const record = form.closest("details");
          const status = record?.querySelector("summary .associate-status");
          if (status) {
            status.textContent = action === "complete_reset_request"
              ? "Completed"
              : (form.querySelector("[name='decision']")?.value === "approve" ? "Approved" : "Rejected");
          }
          if (action === "complete_reset_request") {
            completed = true;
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
            navigating = true;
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
          navigating = true;
          window.location.reload();
        }
      }
    } finally {
      if (!navigating) {
        pendingAssociateForms.delete(form);
        if (button && !completed) button.disabled = buttonWasDisabled;
      }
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
