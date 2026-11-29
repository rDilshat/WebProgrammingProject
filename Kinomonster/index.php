<?php

// Главная страница сайта — project.php.
// Этот файл нужен, чтобы адрес сайта без пути (https://.../) не давал "Not Found".
header('Location: project.php', true, 302);
exit;
