<?php
class User {
    private $conn;
    private $table_name = "users";

    public $id;
    public $number;
    public $name;
    public $created_at;

    public function __construct($db) {
        $this->conn = $db;
    }

    // Создание пользователя
    public function create() {
        $query = "INSERT INTO " . $this->table_name . " 
                 (number, name) 
                  VALUES (:number, :name)";

        $stmt = $this->conn->prepare($query);

        // Очистка данных
        $this->number = htmlspecialchars(strip_tags($this->number));
        $this->name = htmlspecialchars(strip_tags($this->name));

        // Привязка параметров
        $stmt->bindParam(":number", $this->number);
        $stmt->bindParam(":name", $this->name);

        if($stmt->execute()) {
            return true;
        }
        return false;
    }

    // Проверка существования пользователя по номеру
    public function exists() {
        $query = "SELECT id FROM " . $this->table_name . " 
                  WHERE number = :number 
                  LIMIT 1";

        $stmt = $this->conn->prepare($query);
        $stmt->bindParam(":number", $this->number);
        $stmt->execute();

        return $stmt->rowCount() > 0;
    }

    // Получение всех пользователей
    public function readAll() {
        $query = "SELECT * FROM " . $this->table_name . " ORDER BY created_at DESC";
        $stmt = $this->conn->prepare($query);
        $stmt->execute();
        return $stmt;
    }

    // Получение пользователей для рассылки
    public function getUsersForMailing($mailing_id, $limit = 100) {
        $query = "SELECT u.* FROM " . $this->table_name . " u
                  WHERE u.id NOT IN (
                      SELECT user_id FROM mailing_users 
                      WHERE mailing_id = :mailing_id AND status = 'sent'
                  )
                  LIMIT :limit";

        $stmt = $this->conn->prepare($query);
        $stmt->bindParam(":mailing_id", $mailing_id);
        $stmt->bindParam(":limit", $limit, PDO::PARAM_INT);
        $stmt->execute();

        return $stmt;
    }
}
