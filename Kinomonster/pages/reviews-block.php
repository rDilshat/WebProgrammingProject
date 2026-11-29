<link rel="stylesheet" href="../css/reviews.css">
<section class="account-panel" id="reviews" aria-labelledby="reviews-heading"
         data-movie-id="<?= (int) $movie['id'] ?>">
  <h2 class="lbl-p" id="reviews-heading">Reviews</h2>
  <p data-review-summary></p>
  <p class="account-message" data-review-message role="status" hidden></p>

  <p class="account-note" data-review-login hidden><a href="../login.html">Log in to leave a review.</a></p>
  <p class="account-note" data-review-already-posted hidden>You have already reviewed this movie.</p>

  <div data-review-form-container hidden>
    <form class="account-form review-form" data-review-form method="post">
      <div>
        <label for="review-rating">Rating (1–5)</label>
        <input type="number" id="review-rating" name="rating" min="1" max="5" step="1" required>
      </div>
      <div>
        <label for="review-comment">Review (up to 1,000 characters)</label>
        <textarea id="review-comment" name="comment" maxlength="1000" rows="3" required></textarea>
      </div>
      <button class="small-button" type="submit">POST REVIEW</button>
    </form>
  </div>

  <ul data-review-list aria-label="Latest reviews"></ul>
  <noscript>Enable JavaScript to view and post reviews.</noscript>
</section>
<script src="../js/reviews.js" defer></script>
