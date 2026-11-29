(() => {
  const dialog = document.querySelector(".admin-dialog");
  if (!dialog) return;

  const title = dialog.querySelector("#admin-dialog-title");
  const description = dialog.querySelector("#admin-dialog-description");
  const icon = dialog.querySelector(".admin-dialog-icon");
  const ok = dialog.querySelector("[data-dialog-ok]");
  const cancel = dialog.querySelector("[data-dialog-cancel]");
  const queue = [];
  let active = null;

  const next = () => {
    if (active || queue.length === 0) return;
    active = queue.shift();
    const options = active.options;
    dialog.dataset.kind = options.kind;
    icon.textContent = options.kind === "success" ? "✓" : options.kind === "error" ? "×" : "!";
    title.textContent = options.title;
    description.textContent = options.description;
    cancel.hidden = !options.confirm;
    dialog.showModal();
    (options.confirm ? cancel : ok).focus();
  };

  const finish = (accepted) => {
    if (!active) return;
    const current = active;
    active = null;
    dialog.close();
    current.resolve(accepted);
    next();
  };

  ok.addEventListener("click", () => finish(true));
  cancel.addEventListener("click", () => finish(false));
  dialog.addEventListener("cancel", (event) => event.preventDefault());

  window.AdminDialogs = {
    show(options) {
      return new Promise((resolve) => {
        queue.push({ options, resolve });
        next();
      });
    },
    success(title, description) {
      return this.show({ kind: "success", title, description });
    },
    error(title, description) {
      return this.show({ kind: "error", title, description });
    },
    confirm(title, description) {
      return this.show({ kind: "warning", title, description, confirm: true });
    }
  };
})();
