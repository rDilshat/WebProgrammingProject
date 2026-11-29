document.querySelectorAll('form[data-movie-action]').forEach((form) => {
  form.addEventListener("submit", (event) => {
    const action = form.dataset.movieAction;
    const messages = {
      deactivate: "Deactivate this movie? It will disappear from the public catalog, but its booking history will be preserved.",
      restore: "Restore this movie to the public catalog?",
      remove: "Delete this movie permanently? Its showtimes, bookings and reviews will be deleted too. This cannot be undone.",
    };
    const message = messages[action];
    if (!window.confirm(message)) {
      event.preventDefault();
    }
  });
});

document.querySelectorAll('form[data-showtime-action="delete"]').forEach((form) => {
  form.addEventListener("submit", (event) => {
    if (!window.confirm("Remove this upcoming showtime? A session with bookings cannot be removed.")) {
      event.preventDefault();
    }
  });
});
