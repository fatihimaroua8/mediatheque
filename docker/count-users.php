<?php
// Affiche le nombre de comptes utilisateurs (0 = base vide, il faut charger les fixtures).
$pdo = new PDO(
    sprintf('mysql:host=%s;dbname=%s;charset=utf8mb4', getenv('DB_HOST'), getenv('DB_NAME')),
    getenv('DB_USER'),
    getenv('DB_PASSWORD')
);
echo (int) $pdo->query('SELECT COUNT(*) FROM `user`')->fetchColumn();
