document.querySelectorAll("[data-associate-reset-request]").forEach((form) => {
  form.addEventListener("submit", async (event) => {
    event.preventDefault();
    const status = form.querySelector("[data-request-status]");
    const button = form.querySelector("button[type='submit']");
    if (button) button.disabled = true;
    if (status) status.textContent = "Submitting request...";
    try {
      const response = await fetch(form.action, {
        method: "POST",
        body: new FormData(form),
        headers: { Accept: "application/json" }
      });
      const result = await response.json();
      if (status) status.textContent = result.message || "Request could not be submitted.";
    } catch {
      if (status) status.textContent = "Request could not be submitted. Please try again.";
    } finally {
      if (button) button.disabled = false;
    }
  });
});

document.querySelectorAll("[data-associate-change-password]").forEach((form) => {
  form.addEventListener("submit", async (event) => {
    event.preventDefault();
    const status = form.querySelector("[data-password-status]");
    const button = form.querySelector("button[type='submit']");
    if (button) button.disabled = true;
    if (status) status.textContent = "Saving password...";
    try {
      const response = await fetch(form.action, {
        method: "POST",
        body: new FormData(form),
        headers: { Accept: "application/json" }
      });
      const result = await response.json();
      if (!response.ok || !result.success) {
        if (status) status.textContent = result.message || "Password could not be changed.";
        return;
      }
      if (status) status.textContent = result.message;
      window.location.assign(result.redirect_url);
    } catch {
      if (status) status.textContent = "Password could not be changed. Please try again.";
    } finally {
      if (button) button.disabled = false;
    }
  });
});

document.querySelectorAll("[data-generate-password]").forEach((button) => {
  button.addEventListener("click", () => {
    const form = button.closest("form");
    const output = form?.querySelector("[data-generated-password]");
    if (!output || !window.crypto?.getRandomValues) return;
    const groups = [
      "ABCDEFGHJKLMNPQRSTUVWXYZ",
      "abcdefghijkmnopqrstuvwxyz",
      "23456789"
    ];
    const alphabet = groups.join("");
    const randomIndex = (limit) => {
      const ceiling = Math.floor(256 / limit) * limit;
      const byte = new Uint8Array(1);
      do { crypto.getRandomValues(byte); } while (byte[0] >= ceiling);
      return byte[0] % limit;
    };
    const password = groups.map((group) => group[randomIndex(group.length)]);
    while (password.length < 12) password.push(alphabet[randomIndex(alphabet.length)]);
    for (let index = password.length - 1; index > 0; index -= 1) {
      const swapIndex = randomIndex(index + 1);
      [password[index], password[swapIndex]] = [password[swapIndex], password[index]];
    }
    output.value = password.join("");
    output.type = "text";
    const toggle = form.querySelector("[data-toggle-password]");
    if (toggle) toggle.textContent = "Hide";
  });
});

document.querySelectorAll("[data-toggle-password]").forEach((button) => {
  button.addEventListener("click", () => {
    const input = button.closest("label")?.querySelector("input");
    if (!input) return;
    input.type = input.type === "password" ? "text" : "password";
    button.textContent = input.type === "password" ? "Show" : "Hide";
  });
});

document.querySelectorAll("[data-copy-password]").forEach((button) => {
  button.addEventListener("click", async () => {
    const input = button.closest("label")?.querySelector("input");
    if (!input || input.value === "") return;
    try {
      await navigator.clipboard.writeText(input.value);
      button.textContent = "Copied";
      window.setTimeout(() => { button.textContent = "Copy"; }, 1500);
    } catch {
      input.focus();
      input.select();
      button.textContent = "Select and copy";
    }
  });
});
