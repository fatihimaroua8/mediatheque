-- Autorise l'utilisateur "app" à créer la base de test (mediatheque_test) pour PHPUnit.
GRANT ALL PRIVILEGES ON `mediatheque%`.* TO 'app'@'%';
FLUSH PRIVILEGES;
