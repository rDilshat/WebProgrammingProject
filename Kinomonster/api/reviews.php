<?php

declare(strict_types=1);

require __DIR__ . '/../config/session.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

function respondToReviews(int $status, array $payload): void
{
    http_response_code($status);
    echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
    exit;
}

$method = $_SERVER['REQUEST_METHOD'];
if ($method !== 'GET' && $method !== 'POST') {
    header('Allow: GET, POST');
    respondToReviews(405, ['success' => false, 'error' => 'Method not allowed.']);
}

$movieIdInput = $_GET['movie_id'] ?? null;
$movieId = is_string($movieIdInput)
    ? filter_var($movieIdInput, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]])
    : false;
if ($movieId === false) {
    respondToReviews(400, ['success' => false, 'error' => 'Choose a valid movie.']);
}

$viewerId = (int) ($_SESSION['user']['id'] ?? 0);
if ($method === 'GET' && $viewerId > 0 && empty($_SESSION['reviews_csrf'])) {
    $_SESSION['reviews_csrf'] = bin2hex(random_bytes(32));
}
$csrfToken = $_SESSION['reviews_csrf'] ?? '';
session_write_close();

if ($method === 'POST') {
    if ($viewerId < 1) {
        respondToReviews(401, ['success' => false, 'error' => 'Log in to leave a review.']);
    }

    $submittedToken = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';
    if ($csrfToken === '' || !hash_equals($csrfToken, $submittedToken)) {
        respondToReviews(403, ['success' => false, 'error' => 'The review form expired. Reload the page and try again.']);
    }

    $request = json_decode(file_get_contents('php://input'), true);
    if (!is_array($request)) {
        respondToReviews(400, ['success' => false, 'error' => 'Send a valid review.']);
    }

    $rating = $request['rating'] ?? null;
    if (!is_int($rating) || $rating < 1 || $rating > 5) {
        respondToReviews(422, ['success' => false, 'error' => 'Choose a whole-number rating from 1 to 5.']);
    }

    $comment = $request['comment'] ?? null;
    $comment = is_string($comment) ? preg_replace('/^\s+|\s+$/u', '', $comment) : null;
    if ($comment === null || $comment === '' || str_contains($comment, "\0")
        || preg_match('/^.{1,1000}$/usD', $comment) !== 1) {
        respondToReviews(422, ['success' => false, 'error' => 'Write a review of 1 to 1,000 characters.']);
    }
}

try {
    $pdo = require __DIR__ . '/../config/database.php';

    $movieQuery = 'SELECT id FROM movies WHERE id = :movie_id AND is_active = TRUE';
    if ($method === 'POST') {
        $pdo->beginTransaction();
        $movieQuery .= ' FOR SHARE';
    }
    $movieStatement = $pdo->prepare($movieQuery);
    $movieStatement->execute(['movie_id' => $movieId]);
    if ($movieStatement->fetchColumn() === false) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        respondToReviews(404, ['success' => false, 'error' => 'This movie is unavailable.']);
    }

    $viewerStatement = $pdo->prepare('SELECT 1 FROM users WHERE id = :viewer_id');
    $viewerStatement->execute(['viewer_id' => $viewerId]);
    $signedIn = $viewerStatement->fetchColumn() !== false;

    $created = false;
    if ($method === 'POST') {
        if (!$signedIn) {
            $pdo->rollBack();
            respondToReviews(401, ['success' => false, 'error' => 'Log in to leave a review.']);
        }

        $insertStatement = $pdo->prepare(
            'INSERT INTO reviews (user_id, movie_id, rating, comment)
             VALUES (:user_id, :movie_id, :rating, :comment)
             ON CONFLICT (user_id, movie_id) DO NOTHING
             RETURNING id'
        );
        $insertStatement->execute([
            'user_id' => $viewerId,
            'movie_id' => $movieId,
            'rating' => $rating,
            'comment' => $comment,
        ]);
        $created = $insertStatement->fetchColumn() !== false;
    }

    $reviewsStatement = $pdo->prepare(
        'SELECT u.first_name AS author, r.rating, r.comment,
                COUNT(*) OVER () AS review_count,
                AVG(r.rating) OVER () AS average_rating,
                COUNT(*) FILTER (WHERE r.user_id = :viewer_id) OVER () AS viewer_review_count
         FROM reviews r
         JOIN users u ON u.id = r.user_id
         WHERE r.movie_id = :movie_id
         ORDER BY r.created_at DESC, r.id DESC
         LIMIT 20'
    );
    $reviewsStatement->execute(['movie_id' => $movieId, 'viewer_id' => $viewerId]);
    $rows = $reviewsStatement->fetchAll();

    $data = [
        'total' => (int) ($rows[0]['review_count'] ?? 0),
        'average' => $rows === [] ? null : round((float) $rows[0]['average_rating'], 1),
        'signed_in' => $signedIn,
        'has_reviewed' => (int) ($rows[0]['viewer_review_count'] ?? 0) > 0,
        'reviews' => array_map(static fn (array $row): array => [
            'author' => $row['author'],
            'rating' => (int) $row['rating'],
            'comment' => $row['comment'],
        ], $rows),
    ];
    if ($data['signed_in'] && !$data['has_reviewed']) {
        $data['csrf_token'] = $csrfToken;
    }

    if ($method === 'POST') {
        $pdo->commit();
        if (!$created) {
            respondToReviews(409, [
                'success' => false,
                'error' => 'You have already reviewed this movie.',
                'data' => $data,
            ]);
        }
    }

    respondToReviews($created ? 201 : 200, ['success' => true, 'data' => $data]);
} catch (PDOException $exception) {
    if (isset($pdo) && $pdo->inTransaction()) {
        $pdo->rollBack();
    }
    error_log($exception->getMessage());
    respondToReviews(503, ['success' => false, 'error' => 'Reviews are temporarily unavailable. Please try again.']);
}
