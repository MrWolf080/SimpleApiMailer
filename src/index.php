<?php

require_once './config/database.php';

$sql = file_get_contents('./database.sql');

$db = new Database();
$connection = $db->getConnection();

try {
    $connection->exec($sql);
    echo 'Таблицы созданы';
} catch (PDOException $e) {
    echo 'Создание таблиц провалено: ' . $e->getMessage();
}
