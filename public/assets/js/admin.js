const adminMessage = document.querySelector(".admin-message");
const adminPendingForms = new WeakSet();

function adminActionDetails(form, data) {
  const path = new URL(form.getAttribute("action"), window.location.origin).pathname;
  const action = String(data.get("action") || "");
  const status = String(data.get("status") || "");
  const decision = String(data.get("decision") || "");
  const plotStatus = form.querySelector("[name='status']");
  const statusLabel = plotStatus?.selectedOptions?.[0]?.textContent.trim();
  let title = form.dataset.successTitle || "Changes saved";
  let confirmation = form.dataset.confirm || "";

  if (path.endsWith("/bookings-create.php")) {
    title = "Plot booked successfully";
    confirmation ||= "Create this booking and mark the selected plot as booked?";
  } else if (path.endsWith("/bookings.php")) {
    title = action === "confirm" ? "Booking confirmed" : "Booking cancelled";
    if (action === "confirm") confirmation ||= "Confirm this booking?";
  } else if (path.endsWith("/booking-details.php")) {
    title = "Booking details updated";
    if (form.dataset.currentPlot && data.get("plot_id") !== form.dataset.currentPlot) {
      confirmation ||= "Transfer this booking to the selected plot? The plot statuses may change.";
    }
  } else if (path.endsWith("/plots.php")) {
    title = action === "create" ? "Plot created" : "Plot information updated";
    if (form.dataset.currentStatus && status !== form.dataset.currentStatus) {
      title = status === "sold" ? "Plot marked as sold"
        : status === "blocked" ? "Plot blocked"
        : form.dataset.currentStatus === "blocked" ? "Plot unblocked"
        : "Plot status updated";
      confirmation ||= `Change the plot status to ${statusLabel || status}?`;
    }
    if (data.has("cancel_incompatible_bookings")) {
      confirmation = `${confirmation ? `${confirmation} ` : ""}Incompatible active bookings may be cancelled.`;
    }
  } else if (path.endsWith("/bulk-plot-status.php")) {
    title = "Plot statuses updated";
  } else if (path.endsWith("/customers.php")) {
    title = "Customer information updated";
  } else if (path.endsWith("/settings.php")) {
    const changedPassword = String(data.get("new_password") || "") !== "";
    const login = form.querySelector("[name='login_id']");
    const changedLogin = login && login.value.trim() !== login.defaultValue.trim();
    title = changedPassword && changedLogin ? "Login ID and password updated"
      : changedPassword ? "Password updated" : "Login credentials updated";
    confirmation ||= "Save these administrator login credentials?";
  } else if (path.endsWith("/commission-workflow.php")) {
    if (action === "record_collection") {
      title = "Payment recorded";
      confirmation ||= "Record this customer payment for verification?";
    } else if (action === "review_collection") {
      title = status === "verified" ? "Payment confirmed" : "Payment status updated";
      confirmation ||= `Update this payment to ${status}?`;
    } else if (action === "complete_milestone") {
      title = data.get("stage") === "agreement" ? "Agreement milestone recorded" : "Registration milestone recorded";
      confirmation ||= "Record this milestone? It may create a commission batch.";
    } else if (action === "review_batch") {
      title = "Commission review completed";
      confirmation ||= `${decision === "approve" ? "Approve" : decision === "reject" ? "Reject" : "Hold"} this commission batch?`;
    }
  } else if (path.endsWith("/commission-rules.php")) {
    title = "Commission rules updated";
    confirmation ||= "Save a new commission rules version?";
  } else if (path.endsWith("/marketing-associate-wallet.php")) {
    title = action === "credit" ? "Wallet credit recorded" : "Wallet credit reversed";
    confirmation ||= action === "credit" ? "Add this wallet credit?" : "Reverse this wallet credit?";
  } else if (path.endsWith("/marketing-associate-withdrawals.php")) {
    title = "Withdrawal updated";
    confirmation ||= `Proceed with this withdrawal action (${action})?`;
  } else if (path.endsWith("/site-visits.php")) {
    title = "Site visit updated";
    if (["cancelled", "rejected"].includes(status)) confirmation ||= `Change this site visit to ${status}?`;
  } else if (path.endsWith("/leads.php")) {
    title = "Lead updated";
  } else if (path.endsWith("/amenities.php")) {
    title = action === "delete" ? "Amenity deleted" : "Amenity saved";
  } else if (path.endsWith("/gallery.php")) {
    title = action === "delete" ? "Gallery image deleted" : "Gallery image saved";
  } else if (path.endsWith("/hero-banners.php")) {
    const active = data.has("active") ? "1" : "0";
    title = action === "delete" ? "Hero image deleted"
      : !data.get("id") ? "Hero image uploaded"
      : form.dataset.currentActive !== active ? (active === "1" ? "Hero image activated" : "Hero image deactivated")
      : "Hero image updated";
  } else if (path.endsWith("/specifications.php")) {
    title = action === "delete" ? "Specification deleted" : "Specification saved";
  } else if (path.endsWith("/projects.php")) {
    title = "Project saved";
  } else if (["reject", "block", "unblock", "delete"].includes(action)) {
    confirmation ||= `Proceed with this ${action} action?`;
  }
  if (!confirmation && ["reject", "block", "unblock", "delete"].includes(action)) {
    confirmation = `Proceed with this ${action} action?`;
  }
  return { title: form.dataset.successTitle || title, confirmation };
}

document.addEventListener("submit", async (event) => {
  const form = event.target;
  if (!(form instanceof HTMLFormElement) || !form.matches("[data-admin-form]")) return;
  event.preventDefault();
  if (adminPendingForms.has(form)) return;
  adminPendingForms.add(form);

  const message = form.querySelector("[data-admin-message]") || adminMessage;
  const data = new FormData(form);
  const action = data.get("action");
  const rejectionReason = form.querySelector("[name='admin_remarks']");
  const button = event.submitter || form.querySelector("button[type='submit']");
  const buttonWasDisabled = button?.disabled;
  let navigating = false;
  if (button) button.disabled = true;

  try {
    if (action === "reject" && rejectionReason && !rejectionReason.value.trim()) {
      await AdminDialogs.error("Rejection reason required", "Enter a reason before rejecting this request.");
      rejectionReason.focus();
      return;
    }
    const details = adminActionDetails(form, data);
    if (details.confirmation && !await AdminDialogs.confirm("Please confirm", details.confirmation)) return;
    if (message) message.textContent = "Saving...";

    let response;
    let result;
    try {
      response = await fetch(form.getAttribute("action"), {
        method: "POST",
        body: data,
        headers: { Accept: "application/json" }
      });
      result = await response.json();
    } catch {
      const text = "The result could not be confirmed. Check the current records before retrying.";
      if (message) message.textContent = text;
      await AdminDialogs.error("Unable to confirm the result", text);
      return;
    }

    const successful = response.ok && result.success === true;
    let text = result.message || (successful ? "The operation completed." : "The operation could not be completed.");
    if (successful && new URL(form.getAttribute("action"), window.location.origin).pathname.endsWith("/bookings-create.php")) {
      const selectedPlot = form.querySelector("[name='plot_id']")?.selectedOptions?.[0]?.textContent.trim().split("·")[0].trim();
      if (selectedPlot) text = `Plot ${selectedPlot}: ${text}`;
    }
    if (successful && typeof result.invite_url === "string" && result.invite_url.startsWith("/")) {
      text += ` Share this link: ${new URL(result.invite_url, window.location.origin).href}`;
    }
    if (message) message.textContent = text;
    if (!successful) {
      await AdminDialogs.error("Action not completed", text);
      return;
    }

    await AdminDialogs.success(details.title, text);
    if (!form.hasAttribute("data-admin-stay")) {
      if (typeof result.redirect_url === "string") {
        const redirectUrl = new URL(result.redirect_url, window.location.origin);
        if (redirectUrl.origin === window.location.origin) {
          navigating = true;
          window.location.assign(redirectUrl.href);
          return;
        }
      }
      navigating = true;
      window.location.reload();
    }
  } finally {
    if (!navigating) {
      adminPendingForms.delete(form);
      if (button) button.disabled = buttonWasDisabled;
    }
  }
});
