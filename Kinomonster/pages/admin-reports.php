<?php

declare(strict_types=1);

require __DIR__ . '/../config/session.php';

// Отчёты доступны только вошедшему пользователю
if (!isset($_SESSION['user'])) {
    header('Location: ../login.html');
    exit;
}

$isAdmin = false;
$databaseError = false;
$results = [];

function e(string $value): string
{
    return htmlspecialchars($value, ENT_QUOTES, 'UTF-8');
}

// Красивый вывод значения в ячейке: деньги, даты, проценты
function formatCell(string $column, mixed $value): string
{
    if ($value === null) {
        return '—';
    }

    if (in_array($column, ['revenue', 'spent', 'price'], true)) {
        return number_format((float) $value, 0, '.', ' ') . ' ₸';
    }

    if ($column === 'starts_at') {
        return date('d.m.Y H:i', strtotime((string) $value));
    }

    if (in_array($column, ['day', 'week'], true)) {
        return date('d.m.Y', strtotime((string) $value));
    }

    if ($column === 'occupancy_percent') {
        return $value . ' %';
    }

    return (string) $value;
}

// 10 отчётов: название, что показывает, какие возможности SQL используются, сам запрос.
// Те же запросы лежат в database/queries.sql.
$reports = [
    [
        'title' => 'Revenue by movie',
        'description' => 'Bookings and revenue for each movie (cancelled bookings excluded).',
        'sql_features' => 'JOIN of 3 tables, COUNT, SUM, GROUP BY, ORDER BY',
        'sql' => "SELECT m.title,
       COUNT(b.id)        AS bookings,
       SUM(b.total_price) AS revenue
FROM bookings b
JOIN showtimes s ON s.id = b.showtime_id
JOIN movies m    ON m.id = s.movie_id
WHERE b.status <> 'cancelled'
GROUP BY m.id, m.title
ORDER BY revenue DESC, m.title",
    ],
    [
        'title' => 'Top rated movies',
        'description' => 'Movies with an average rating of 4 or higher and at least 2 reviews.',
        'sql_features' => 'JOIN, AVG, COUNT, GROUP BY, HAVING',
        'sql' => "SELECT m.title,
       ROUND(AVG(r.rating), 2) AS avg_rating,
       COUNT(r.id)             AS reviews
FROM movies m
JOIN reviews r ON r.movie_id = m.id
GROUP BY m.id, m.title
HAVING AVG(r.rating) >= 4 AND COUNT(r.id) >= 2
ORDER BY avg_rating DESC, reviews DESC",
    ],
    [
        'title' => 'Movies without bookings this week',
        'description' => 'Movies that have no active bookings for the next 7 days.',
        'sql_features' => 'LEFT JOIN, IS NULL check via HAVING COUNT = 0, date filter',
        'sql' => "SELECT m.title
FROM movies m
LEFT JOIN showtimes s
       ON s.movie_id = m.id
      AND s.starts_at BETWEEN NOW() AND NOW() + INTERVAL '7 days'
LEFT JOIN bookings b
       ON b.showtime_id = s.id
      AND b.status <> 'cancelled'
GROUP BY m.id, m.title
HAVING COUNT(b.id) = 0
ORDER BY m.title",
    ],
    [
        'title' => 'Users who spent more than average',
        'description' => 'Customers whose total spending is above the average customer.',
        'sql_features' => 'Subquery in HAVING, JOIN, SUM, AVG',
        'sql' => "SELECT u.first_name || ' ' || u.last_name AS user_name,
       u.email,
       SUM(b.total_price) AS spent
FROM users u
JOIN bookings b ON b.user_id = u.id
WHERE b.status <> 'cancelled'
GROUP BY u.id
HAVING SUM(b.total_price) > (
    SELECT AVG(user_total)
    FROM (
        SELECT SUM(total_price) AS user_total
        FROM bookings
        WHERE status <> 'cancelled'
        GROUP BY user_id
    ) AS totals
)
ORDER BY spent DESC",
    ],
    [
        'title' => 'Bookings per day (last 30 days)',
        'description' => 'How many bookings were made each day and how much they earned.',
        'sql_features' => 'Date-based query, DATE(), COUNT, SUM, GROUP BY',
        'sql' => "SELECT DATE(b.created_at)  AS day,
       COUNT(*)            AS bookings,
       SUM(b.total_price)  AS revenue
FROM bookings b
WHERE b.created_at >= CURRENT_DATE - INTERVAL '30 days'
  AND b.status <> 'cancelled'
GROUP BY DATE(b.created_at)
ORDER BY day",
    ],
    [
        'title' => 'Most popular showtime in each hall',
        'description' => 'The showtime with the most sold seats in every hall.',
        'sql_features' => 'JOIN of 4 tables, MAX, correlated subquery, GROUP BY, HAVING',
        'sql' => "SELECT h.name AS hall,
       m.title,
       s.starts_at,
       COUNT(bs.id) AS seats_sold
FROM halls h
JOIN showtimes s      ON s.hall_id = h.id
JOIN movies m         ON m.id = s.movie_id
JOIN booking_seats bs ON bs.showtime_id = s.id AND bs.is_active
GROUP BY h.id, h.name, m.title, s.id, s.starts_at
HAVING COUNT(bs.id) = (
    SELECT MAX(seat_total)
    FROM (
        SELECT COUNT(*) AS seat_total
        FROM booking_seats bs2
        JOIN showtimes s2 ON s2.id = bs2.showtime_id
        WHERE bs2.is_active AND s2.hall_id = h.id
        GROUP BY bs2.showtime_id
    ) AS per_showtime
)
ORDER BY h.name, s.starts_at
LIMIT 10",
    ],
    [
        'title' => 'Hall occupancy (last 30 days)',
        'description' => 'Share of seats sold in each hall over the past 30 days.',
        'sql_features' => 'LEFT JOIN, COUNT DISTINCT, calculation, date filter',
        'sql' => "SELECT h.name AS hall,
       COUNT(DISTINCT s.id) AS showtimes,
       COUNT(bs.id)         AS seats_sold,
       ROUND(100.0 * COUNT(bs.id) / (COUNT(DISTINCT s.id) * h.capacity), 1) AS occupancy_percent
FROM halls h
JOIN showtimes s           ON s.hall_id = h.id
                          AND s.starts_at BETWEEN NOW() - INTERVAL '30 days' AND NOW()
LEFT JOIN booking_seats bs ON bs.showtime_id = s.id AND bs.is_active
GROUP BY h.id, h.name, h.capacity
ORDER BY occupancy_percent DESC",
    ],
    [
        'title' => 'Top 5 genres',
        'description' => 'Genres with the most sold seats.',
        'sql_features' => 'JOIN through many-to-many table, COUNT, GROUP BY, LIMIT',
        'sql' => "SELECT g.name AS genre,
       COUNT(bs.id) AS seats_sold
FROM genres g
JOIN movie_genres mg  ON mg.genre_id = g.id
JOIN showtimes s      ON s.movie_id = mg.movie_id
JOIN booking_seats bs ON bs.showtime_id = s.id AND bs.is_active
GROUP BY g.id, g.name
ORDER BY seats_sold DESC
LIMIT 5",
    ],
    [
        'title' => 'Upcoming showtimes up to 3000 ₸',
        'description' => 'Showtimes in the next 2 days with a price up to 3000 ₸ and the number of free seats.',
        'sql_features' => 'Filtering by several conditions, subquery, JOIN, sorting',
        'sql' => "SELECT m.title,
       h.name AS hall,
       s.starts_at,
       s.price,
       h.capacity - (
           SELECT COUNT(*) FROM booking_seats bs
           WHERE bs.showtime_id = s.id AND bs.is_active
       ) AS free_seats
FROM showtimes s
JOIN movies m ON m.id = s.movie_id
JOIN halls h  ON h.id = s.hall_id
WHERE s.starts_at BETWEEN NOW() AND NOW() + INTERVAL '2 days'
  AND s.price <= 3000
  AND m.is_active
ORDER BY s.starts_at, s.price
LIMIT 20",
    ],
    [
        'title' => 'New users per week',
        'description' => 'How many users registered each week.',
        'sql_features' => 'Date-based statistics, DATE_TRUNC, COUNT, GROUP BY',
        'sql' => "SELECT DATE_TRUNC('week', created_at)::date AS week,
       COUNT(*) AS new_users
FROM users
GROUP BY week
ORDER BY week",
    ],
];

try {
    $pdo = require __DIR__ . '/../config/database.php';

    // Роль проверяем по базе, как в admin.php
    $statement = $pdo->prepare('SELECT role FROM users WHERE id = :id');
    $statement->execute(['id' => (int) $_SESSION['user']['id']]);
    $isAdmin = $statement->fetchColumn() === 'admin';

    if ($isAdmin) {
        foreach ($reports as $index => $report) {
            // Ошибка в одном отчёте не ломает всю страницу
            try {
                $results[$index] = ['rows' => $pdo->query($report['sql'])->fetchAll(), 'error' => false];
            } catch (PDOException $exception) {
                error_log($exception->getMessage());
                $results[$index] = ['rows' => [], 'error' => true];
            }
        }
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
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Reports — KinoMonster Admin</title>
  <link rel="stylesheet" href="../css/main.css">
  <link rel="stylesheet" href="../css/header.css">
  <link rel="stylesheet" href="../css/footer.css">
  <link rel="stylesheet" href="../css/admin-reports.css">
  <script src="../js/main.js" defer></script>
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
      <h1>Reports are temporarily unavailable</h1>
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
            <li><a href="admin.php#dashboard">Dashboard</a></li>
            <li><a href="admin.php#users">Users</a></li>
            <li><a href="admin.php#bookings">Bookings</a></li>
            <li><a href="../admin-movies.php">Movies</a></li>
            <li><a href="admin-reports.php" class="admin-link-active" aria-current="page">Reports</a></li>
            <li><a href="logout.php">Logout</a></li>
          </ul>
        </nav>
      </aside>

      <div class="admin-content">
        <section class="account-panel">
          <p class="lbl-p">Reports</p>
          <p class="account-note">Statistics calculated from the database. Open “Show SQL” under a report to see its query.</p>

          <nav class="report-index" aria-label="Reports list">
            <ol>
              <?php foreach ($reports as $index => $report): ?>
                <li><a href="#report-<?= $index + 1 ?>"><?= e($report['title']) ?></a></li>
              <?php endforeach; ?>
            </ol>
          </nav>
        </section>

        <?php foreach ($reports as $index => $report): ?>
          <?php $result = $results[$index]; ?>
          <section class="account-panel report" id="report-<?= $index + 1 ?>">
            <p class="lbl-p"><?= $index + 1 ?>. <?= e($report['title']) ?></p>
            <p class="account-note"><?= e($report['description']) ?></p>

            <?php if ($result['error']): ?>
              <p class="account-message error" role="alert">This report could not be loaded. Please try again later.</p>
            <?php elseif ($result['rows'] === []): ?>
              <p class="account-note">No data for this report yet.</p>
            <?php else: ?>
              <div class="table-wrapper">
                <table class="data-table">
                  <thead>
                    <tr>
                      <?php foreach (array_keys($result['rows'][0]) as $column): ?>
                        <th scope="col"><?= e(ucfirst(str_replace('_', ' ', $column))) ?></th>
                      <?php endforeach; ?>
                    </tr>
                  </thead>
                  <tbody>
                    <?php foreach ($result['rows'] as $row): ?>
                      <tr>
                        <?php foreach ($row as $column => $value): ?>
                          <td><?= e(formatCell($column, $value)) ?></td>
                        <?php endforeach; ?>
                      </tr>
                    <?php endforeach; ?>
                  </tbody>
                </table>
              </div>
            <?php endif; ?>

            <details class="report-sql">
              <summary>Show SQL · <?= e($report['sql_features']) ?></summary>
              <pre><code><?= e($report['sql']) ?></code></pre>
            </details>
          </section>
        <?php endforeach; ?>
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
