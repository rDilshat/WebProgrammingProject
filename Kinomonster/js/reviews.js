const reviewSection = document.querySelector("#reviews");

if (reviewSection) {
  const reviewUrl = new URL("../api/reviews.php", window.location.href);
  reviewUrl.searchParams.set("movie_id", reviewSection.dataset.movieId);

  const summary = reviewSection.querySelector("[data-review-summary]");
  const message = reviewSection.querySelector("[data-review-message]");
  const list = reviewSection.querySelector("[data-review-list]");
  const loginPrompt = reviewSection.querySelector("[data-review-login]");
  const alreadyPosted = reviewSection.querySelector("[data-review-already-posted]");
  const formContainer = reviewSection.querySelector("[data-review-form-container]");
  const form = reviewSection.querySelector("[data-review-form]");
  const submitButton = form.querySelector("button");
  let csrfToken = "";

  function showReviewMessage(text, type) {
    message.textContent = text;
    message.classList.toggle("success", type === "success");
    message.classList.toggle("error", type === "error");
    message.hidden = !text;
  }

  function renderReviews(data) {
    const reviewCount = data.total === 1 ? "1 review" : data.total + " reviews";
    summary.textContent = data.total === 0
      ? "No reviews yet."
      : "Average rating: " + data.average.toFixed(1) + "/5 · " + reviewCount;
    if (data.total > data.reviews.length) {
      summary.textContent += " · Showing the " + data.reviews.length + " latest";
    }

    csrfToken = data.csrf_token ?? "";
    loginPrompt.hidden = data.signed_in;
    alreadyPosted.hidden = !data.has_reviewed;
    formContainer.hidden = !data.signed_in || data.has_reviewed;

    const items = data.reviews.map((review) => {
      const item = document.createElement("li");
      item.className = "account-note";

      const author = document.createElement("strong");
      author.textContent = review.author + " · " + review.rating + "/5";

      const comment = document.createElement("p");
      comment.textContent = review.comment;
      comment.style.overflowWrap = "anywhere";
      comment.style.whiteSpace = "pre-wrap";

      item.append(author, comment);
      return item;
    });
    list.replaceChildren(...items);
  }

  async function loadReviews() {
    summary.textContent = "Loading reviews…";
    try {
      const response = await fetch(reviewUrl, { headers: { Accept: "application/json" } });
      const result = await response.json();
      if (!response.ok) {
        summary.textContent = "";
        showReviewMessage(result.error, "error");
        return;
      }
      renderReviews(result.data);
    } catch {
      summary.textContent = "";
      showReviewMessage("Could not load reviews. Try reloading the page.", "error");
    }
  }

  form.addEventListener("submit", async (event) => {
    event.preventDefault();
    if (submitButton.disabled) {
      return;
    }

    const rating = form.elements.rating.valueAsNumber;
    const comment = form.elements.comment.value.trim();
    if (!Number.isInteger(rating) || rating < 1 || rating > 5) {
      showReviewMessage("Choose a whole-number rating from 1 to 5.", "error");
      form.elements.rating.focus();
      return;
    }
    if (!comment || [...comment].length > 1000) {
      showReviewMessage("Write a review of 1 to 1,000 characters.", "error");
      form.elements.comment.focus();
      return;
    }

    submitButton.disabled = true;
    showReviewMessage("Posting review…");
    try {
      const response = await fetch(reviewUrl, {
        method: "POST",
        headers: {
          Accept: "application/json",
          "Content-Type": "application/json",
          "X-CSRF-Token": csrfToken,
        },
        body: JSON.stringify({ rating, comment }),
      });
      const result = await response.json();

      if (result.data) {
        renderReviews(result.data);
      }
      if (!response.ok) {
        if (response.status === 401) {
          formContainer.hidden = true;
          loginPrompt.hidden = false;
        }
        showReviewMessage(result.error, "error");
        return;
      }

      form.reset();
      showReviewMessage("Your review was posted.", "success");
    } catch {
      showReviewMessage("Could not post the review. Please try again.", "error");
    } finally {
      submitButton.disabled = false;
    }
  });

  loadReviews();
}
