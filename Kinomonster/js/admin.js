// Админ-панель: подтверждение опасных действий

// Удаление пользователя
document.querySelectorAll("form[data-confirm]").forEach((form) => {
  form.addEventListener("submit", (event) => {
    if (!window.confirm(form.dataset.confirm)) {
      event.preventDefault();
    }
  });
});

// Отмена брони (статус cancelled)
document.querySelectorAll("form[data-confirm-cancel]").forEach((form) => {
  form.addEventListener("submit", (event) => {
    const status = form.querySelector("select[name='status']").value;

    if (status === "cancelled" && !window.confirm("Cancel this booking? Its seats will become available again.")) {
      event.preventDefault();
    }
  });
});
