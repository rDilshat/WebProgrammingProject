<?php

declare(strict_types=1);

require __DIR__ . '/../config/session.php';

if (!isset($_SESSION['user'])) {
    header('Location: ../login.html');
    exit;
}

$movies = [];
$statuses = ['pending', 'confirmed', 'cancelled'];
$isAdmin = false;
$databaseError = false;
$users = [];
$bookings = [];
$editingMovieId = (string) ($_GET['edit_movie'] ?? '');

function e(string $value): string
{
    return htmlspecialchars($value, ENT_QUOTES, 'UTF-8');
}

try {
    $pdo = require __DIR__ . '/../config/database.php';

    $statement = $pdo->prepare('SELECT role FROM users WHERE id = :id');
    $statement->execute(['id' => (int) $_SESSION['user']['id']]);
    $isAdmin = $statement->fetchColumn() === 'admin';

    if ($isAdmin) {
        $movieRows = $pdo->query(
            'SELECT id, slug, title, poster, is_active
             FROM movies
             ORDER BY title'
        )->fetchAll();
        foreach ($movieRows as $movieRow) {
            $movies[$movieRow['slug']] = $movieRow;
        }

        if (isset($movies[$editingMovieId])) {
            header('Location: ../admin-movies.php?edit=' . (int) $movies[$editingMovieId]['id'] . '#movie-form');
            exit;
        }

        // Удаление пользователя: нельзя удалить себя и других администраторов.
        // Брони, места и отзывы пользователя удаляются каскадно (ON DELETE CASCADE).
        if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'delete_user') {
            $userId = (int) ($_POST['user_id'] ?? 0);

            if ($userId === (int) $_SESSION['user']['id']) {
                header('Location: admin.php?status=user_self#users');
                exit;
            }

            $statement = $pdo->prepare("DELETE FROM users WHERE id = :id AND role = 'user'");
            $statement->execute(['id' => $userId]);

            header('Location: admin.php?status=' . ($statement->rowCount() === 1 ? 'user_deleted' : 'user_denied') . '#users');
            exit;
        }

        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $bookingId = (int) ($_POST['booking_id'] ?? 0);
            $status = (string) ($_POST['status'] ?? '');

            if ($bookingId > 0 && in_array($status, $statuses, true)) {
                try {
                    $pdo->beginTransaction();
                    $statement = $pdo->prepare('UPDATE bookings SET status = :status WHERE id = :id');
                    $statement->execute(['status' => $status, 'id' => $bookingId]);
                    $statement = $pdo->prepare(
                        'UPDATE booking_seats
                         SET is_active = :is_active
                         WHERE booking_id = :booking_id'
                    );
                    $statement->execute([
                        // PDO передаёт false как пустую строку, поэтому boolean пишем текстом
                        'is_active' => $status !== 'cancelled' ? 'true' : 'false',
                        'booking_id' => $bookingId,
                    ]);
                    $pdo->commit();
                } catch (PDOException $exception) {
                    if ($pdo->inTransaction()) {
                        $pdo->rollBack();
                    }
                    // 23505: места этой брони уже занял кто-то другой
                    if ($exception->getCode() !== '23505') {
                        throw $exception;
                    }
                    header('Location: admin.php?status=seats_taken#bookings');
                    exit;
                }
                header('Location: admin.php?status=updated#bookings');
            } else {
                header('Location: admin.php?status=invalid#bookings');
            }
            exit;
        }

        $users = $pdo->query(
            'SELECT id, first_name, last_name, email, role, created_at
             FROM users
             ORDER BY id'
        )->fetchAll();

        $bookings = $pdo->query(
            "SELECT b.id, b.status, s.starts_at,
                    m.slug AS movie_slug, m.title AS movie_title,
                    u.first_name, u.last_name, u.email,
                    COALESCE(
                        STRING_AGG(bs.seat_number::text, ', ' ORDER BY bs.seat_number)
                            FILTER (WHERE bs.is_active),
                        ''
                    ) AS seats
             FROM bookings b
             JOIN showtimes s ON s.id = b.showtime_id
             JOIN movies m ON m.id = s.movie_id
             JOIN users u ON u.id = b.user_id
             LEFT JOIN booking_seats bs
               ON bs.booking_id = b.id AND bs.showtime_id = b.showtime_id
             GROUP BY b.id, s.starts_at, m.slug, m.title,
                      u.first_name, u.last_name, u.email
             ORDER BY b.created_at DESC"
        )->fetchAll();
    }
} catch (PDOException $exception) {
    error_log($exception->getMessage());
    $databaseError = true;
}

if ($databaseError) {
    http_response_code(503);
} elseif (!$isAdmin) {
    http_response_code(403);
}

$messages = [
    'updated' => ['success', 'Booking status has been updated.'],
    'seats_taken' => ['error', 'This booking cannot be restored: some of its seats are already booked by another user.'],
    'invalid' => ['error', 'Please choose a valid booking and status.'],
];
$message = $messages[$_GET['status'] ?? ''] ?? null;

$userMessages = [
    'user_deleted' => ['success', 'User has been deleted together with their bookings and reviews.'],
    'user_self' => ['error', 'You cannot delete your own account.'],
    'user_denied' => ['error', 'This user cannot be deleted (administrators cannot be deleted).'],
];
$userMessage = $userMessages[$_GET['status'] ?? ''] ?? null;
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Admin Panel — KinoMonster</title>
  <link rel="stylesheet" href="../css/main.css">
  <link rel="stylesheet" href="../css/header.css">
  <link rel="stylesheet" href="../css/footer.css">
  <script src="../js/main.js" defer></script>
  <script src="../js/admin.js" defer></script>
</head>
<body>
<header>
  <nav class="header-nav nav-desktop" aria-label="Main navigation">
    <div class="header-nav-elems default-container">
      <ul>
        <li>
          <a href="../project.php" class="logo">
            <img src="../photos/logo_kinomonster.svg" alt="KinoMonster">
          </a>
        </li>
      </ul>
      <ul class="second-menu">
        <li><a href="../project.php">HOME</a></li>
        <li><a href="search.php">MOVIES</a></li>
        <li><a href="../login.html">LOG IN</a></li>
        <li><a href="../register.html">REGISTER</a></li>
      </ul>
    </div>
  </nav>

  <nav class="nav-mobile" aria-label="Mobile navigation">
    <div class="header-nav-elems-mobile">
      <ul>
        <li class="mobile-btn">
          <img src="../photos/menuicon.svg" alt="Menu">
        </li>
        <li>
          <a href="../project.php" class="logo">
            <img src="../photos/logo_kinomonster.svg" alt="KinoMonster">
          </a>
        </li>
      </ul>
      <ul class="second-menu-mobile">
        <li><a href="../project.php">HOME</a></li>
        <li><a href="search.php">MOVIES</a></li>
        <li><a href="../login.html">LOG IN</a></li>
        <li><a href="../register.html">REGISTER</a></li>
      </ul>
    </div>
  </nav>
</header>

<main class="flow-page default-container">
  <?php if ($databaseError): ?>
    <section class="empty-state">
      <h1>Admin panel is temporarily unavailable</h1>
      <p>The service is temporarily unavailable. Please try again later.</p>
    </section>
  <?php elseif (!$isAdmin): ?>
    <section class="empty-state">
      <h1>Access denied</h1>
      <p>This page is available to administrators only.</p>
      <a class="text-button" href="../project.php">BACK TO HOME</a>
    </section>
  <?php else: ?>
    <div class="admin-layout">
      <aside class="admin-sidebar">
        <p class="admin-title">ADMIN PANEL</p>
        <nav aria-label="Admin navigation">
          <ul>
            <li><a href="#dashboard">Dashboard</a></li>
            <li><a href="#users">Users</a></li>
            <li><a href="#bookings">Bookings</a></li>
            <li><a href="../admin-movies.php">Movies</a></li>
            <li><a href="admin-reports.php">Reports</a></li>
            <li><a href="logout.php">Logout</a></li>
          </ul>
        </nav>
      </aside>

      <div class="admin-content">
        <?php if ($message !== null): ?>
          <p class="account-message <?= $message[0] ?>" role="status"><?= e($message[1]) ?></p>
        <?php endif; ?>

        <section class="account-panel" id="dashboard">
          <p class="lbl-p">Dashboard</p>
          <ul class="stat-cards">
            <li><span><?= count($users) ?></span>Users</li>
            <li><span><?= count($bookings) ?></span>Bookings</li>
            <li><span><?= count($movies) ?></span>Movies</li>
          </ul>
        </section>

        <section class="account-panel" id="movies">
          <p class="lbl-p">Movies</p>
          <a class="text-button" href="../admin-movies.php">MANAGE MOVIES</a>

          <div class="table-wrapper">
            <table class="data-table">
              <thead>
                <tr>
                  <th scope="col">Poster</th>
                  <th scope="col">Title</th>
                  <th scope="col">Status</th>
                  <th scope="col">Actions</th>
                </tr>
              </thead>
              <tbody>
                <?php foreach ($movies as $movie): ?>
                  <tr>
                    <td><img class="admin-movie-poster" src="../photos/<?= e($movie['poster']) ?>" alt=""></td>
                    <td><?= e($movie['title']) ?></td>
                    <td><?= $movie['is_active'] ? 'Active' : 'Inactive' ?></td>
                    <td>
                      <a class="small-button text-button" href="../admin-movies.php?edit=<?= (int) $movie['id'] ?>#movie-form">EDIT</a>
                    </td>
                  </tr>
                <?php endforeach; ?>
              </tbody>
            </table>
          </div>
        </section>

        <section class="account-panel" id="users">
          <p class="lbl-p">Users</p>

          <?php if ($userMessage !== null): ?>
            <p class="account-message <?= $userMessage[0] ?>" role="status"><?= e($userMessage[1]) ?></p>
          <?php endif; ?>

          <div class="table-wrapper">
            <table class="data-table">
              <thead>
                <tr>
                  <th scope="col">ID</th>
                  <th scope="col">Name</th>
                  <th scope="col">Email</th>
                  <th scope="col">Role</th>
                  <th scope="col">Registered</th>
                  <th scope="col">Actions</th>
                </tr>
              </thead>
              <tbody>
                <?php foreach ($users as $user): ?>
                  <tr>
                    <td><?= e((string) $user['id']) ?></td>
                    <td><?= e($user['first_name'] . ' ' . $user['last_name']) ?></td>
                    <td><?= e($user['email']) ?></td>
                    <td><?= e(ucfirst($user['role'])) ?></td>
                    <td><?= e(date('d.m.Y', strtotime($user['created_at']))) ?></td>
                    <td>
                      <?php if ($user['role'] === 'user'): ?>
                        <form action="admin.php" method="post"
                              data-confirm="Delete user <?= e($user['email']) ?>? Their bookings and reviews will be deleted too.">
                          <input type="hidden" name="action" value="delete_user">
                          <input type="hidden" name="user_id" value="<?= e((string) $user['id']) ?>">
                          <button type="submit" class="small-button danger-button">DELETE</button>
                        </form>
                      <?php else: ?>
                        —
                      <?php endif; ?>
                    </td>
                  </tr>
                <?php endforeach; ?>
              </tbody>
            </table>
          </div>
        </section>

        <section class="account-panel" id="bookings">
          <p class="lbl-p">Bookings</p>

          <?php if ($bookings === []): ?>
            <p class="account-note">There are no bookings yet.</p>
          <?php else: ?>
            <div class="table-wrapper">
              <table class="data-table">
                <thead>
                  <tr>
                    <th scope="col">ID</th>
                    <th scope="col">User</th>
                    <th scope="col">Movie</th>
                    <th scope="col">Date</th>
                    <th scope="col">Time</th>
                    <th scope="col">Seats</th>
                    <th scope="col">Status</th>
                  </tr>
                </thead>
                <tbody>
                  <?php foreach ($bookings as $booking): ?>
                    <tr>
                      <td>#<?= e((string) $booking['id']) ?></td>
                      <td><?= e($booking['first_name'] . ' ' . $booking['last_name']) ?><br><small><?= e($booking['email']) ?></small></td>
                      <td><?= e($booking['movie_title']) ?></td>
                      <td><?= e(date('d.m.Y', strtotime($booking['starts_at']))) ?></td>
                      <td><?= e(date('H:i', strtotime($booking['starts_at']))) ?></td>
                      <td><?= e($booking['seats']) ?></td>
                      <td>
                        <form class="status-form" action="admin.php" method="post" data-confirm-cancel>
                          <input type="hidden" name="booking_id" value="<?= e((string) $booking['id']) ?>">
                          <label class="visually-hidden" for="status-<?= e((string) $booking['id']) ?>">Status of booking #<?= e((string) $booking['id']) ?></label>
                          <select id="status-<?= e((string) $booking['id']) ?>" name="status">
                            <?php foreach ($statuses as $status): ?>
                              <option value="<?= $status ?>" <?= $status === $booking['status'] ? 'selected' : '' ?>><?= ucfirst($status) ?></option>
                            <?php endforeach; ?>
                          </select>
                          <button type="submit" class="small-button">SAVE</button>
                        </form>
                      </td>
                    </tr>
                  <?php endforeach; ?>
                </tbody>
              </table>
            </div>
          <?php endif; ?>
        </section>
      </div>
    </div>
  <?php endif; ?>
</main>

<footer class="footer">
  <div class="footer-content">
    <div class="footer-section">
      <h4>Main links</h4>
      <a href="../project.php">Home</a>
      <a href="search.php">Movies</a>
    </div>
    <div class="footer-section">
      <h4>Account</h4>
      <a href="../login.html">Log In</a>
      <a href="../register.html">Register</a>
    </div>
  </div>

  <div class="social-media">
    <span>Follow us via social media:</span>
    <div class="icons">
      <a href="https://www.youtube.com" target="_blank" rel="noopener"><img src="../photos/youtube.svg" alt="YouTube"></a>
      <a href="https://www.facebook.com" target="_blank" rel="noopener"><img src="../photos/facebook.svg" alt="Facebook"></a>
      <a href="https://www.instagram.com" target="_blank" rel="noopener"><img src="../photos/instagramm.svg" alt="Instagram"></a>
      <a href="https://vk.com" target="_blank" rel="noopener"><img src="../photos/vk.svg" alt="VK"></a>
      <a href="https://telegram.org" target="_blank" rel="noopener"><img src="../photos/telegramm.svg" alt="Telegram"></a>
    </div>
  </div>

  <div class="footer-bottom">
    <p>© KinoMonster.com All rights reserved.</p>
  </div>
</footer>
</body>
</html>
