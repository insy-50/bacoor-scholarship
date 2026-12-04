<?php

$host     = getenv('DB_HOST') ?: "localhost";
$port     = getenv('DB_PORT') ?: "3306";
$dbname   = getenv('DB_NAME') ?: "scholarship_db";
$username = getenv('DB_USER') ?: "root";
$password = getenv('DB_PASS') ?: "";

$options = [
    PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
];

// Enable SSL if Aiven's ca.pem is present in the same /api folder
if (file_exists(__DIR__ . '/ca.pem')) {
    $options[PDO::MYSQL_ATTR_SSL_CA] = __DIR__ . '/ca.pem';
}

try {

    $conn = new PDO(
        "mysql:host=$host;port=$port;dbname=$dbname;charset=utf8mb4",
        $username,
        $password,
        $options
    );

} catch (PDOException $e) {

    error_log($e->getMessage());
    http_response_code(500);
    exit("Database connection failed. Please check your database settings.");

}

?>
