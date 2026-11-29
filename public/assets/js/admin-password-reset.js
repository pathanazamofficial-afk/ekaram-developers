const resetToken = document.querySelector("#admin-reset-token");
if (resetToken && window.location.hash) {
  resetToken.value = window.location.hash.slice(1);
  history.replaceState(null, "", window.location.pathname);
}
