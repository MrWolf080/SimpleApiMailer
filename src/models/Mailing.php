<?php
class Mailing {
    private $conn;
    private $table_name = "mailings";
    private $user_table = "mailing_users";

    public $id;
    public $name;
    public $message;
    public $status;
    public $created_at;
    public $started_at;
    public $completed_at;

    public function __construct($db) {
        $this->conn = $db;
    }

    // Создание рассылки
    public function create() {
        $query = "INSERT INTO " . $this->table_name . " 
                 (name, message) 
                  VALUES (:name, :message)";

        $stmt = $this->conn->prepare($query);

        $this->name = htmlspecialchars(strip_tags($this->name));
        $this->message = htmlspecialchars(strip_tags($this->message));

        $stmt->bindParam(":name", $this->name);
        $stmt->bindParam(":message", $this->message);

        if($stmt->execute()) {
            $this->id = $this->conn->lastInsertId();

            // Добавляем всех пользователей в очередь рассылки
            $this->addAllUsersToMailing();

            return true;
        }
        return false;
    }

    // Добавление всех пользователей в очередь рассылки
    private function addAllUsersToMailing() {
        $query = "INSERT INTO " . $this->user_table . " (mailing_id, user_id)
                  SELECT :mailing_id, id FROM users";

        $stmt = $this->conn->prepare($query);
        $stmt->bindParam(":mailing_id", $this->id);
        $stmt->execute();
    }

    // Получение всех рассылок
    public function readAll() {
        $query = "SELECT * FROM " . $this->table_name . " ORDER BY created_at DESC";
        $stmt = $this->conn->prepare($query);
        $stmt->execute();
        return $stmt;
    }

    // Запуск рассылки
    public function startMailing($batch_size = 100) {
        // Обновляем статус рассылки
        $query = "UPDATE " . $this->table_name . " 
                  SET status = 'processing', started_at = NOW() 
                  WHERE id = :id AND status = 'pending'";

        $stmt = $this->conn->prepare($query);
        $stmt->bindParam(":id", $this->id);

        if($stmt->execute() && $stmt->rowCount() > 0) {
            $this->processMailingBatch($batch_size);
            return true;
        }
        return false;
    }

    // Обработка партии рассылки
    private function processMailingBatch($batch_size) {
        // Получаем пользователей для текущей партии
        $query = "SELECT mu.id, u.number, u.name 
              FROM " . $this->user_table . " mu
              JOIN users u ON mu.user_id = u.id
              WHERE mu.mailing_id = :mailing_id 
              AND mu.status = 'pending'
              LIMIT :limit";

        $stmt = $this->conn->prepare($query);
        $stmt->bindParam(":mailing_id", $this->id);
        $stmt->bindParam(":limit", $batch_size, PDO::PARAM_INT);
        $stmt->execute();

        $users = $stmt->fetchAll(PDO::FETCH_ASSOC);

        // Если пользователей нет - завершаем рассылку
        if(empty($users)) {
            $this->completeMailing();
            return;
        }

        foreach($users as $user) {
            // Фиктивная отправка
            $success = $this->sendMessage($user['number'], $user['name']);

            // Обновляем статус отправки
            $update_query = "UPDATE " . $this->user_table . " 
                        SET status = :status, sent_at = NOW() 
                        WHERE id = :id";

            $update_stmt = $this->conn->prepare($update_query);
            $status = $success ? 'sent' : 'failed';
            $update_stmt->bindParam(":status", $status);
            $update_stmt->bindParam(":id", $user['id']);
            $update_stmt->execute();
        }

        // Проверяем, завершена ли рассылка
        $this->checkMailingCompletion();
    }

    // Метод завершения рассылки
    private function completeMailing() {
        $query = "UPDATE " . $this->table_name . " 
              SET status = 'completed', completed_at = NOW() 
              WHERE id = :id";

        $stmt = $this->conn->prepare($query);
        $stmt->bindParam(":id", $this->id);
        $stmt->execute();

        echo "Рассылка #{$this->id} завершена!\n";
    }

    // Фиктивный метод отправки сообщения
    private function sendMessage($phone_number, $name) {
        // В реальном приложении здесь был бы код отправки SMS/email
        // Считаем, что отправка всегда успешна
        echo "Отправка сообщения для: $name ($phone_number)\n";

        // Имитация работы (можно убрать в продакшене)
        usleep(100000); // 0.1 секунда задержки

        return true;
    }

    // Проверка завершения рассылки
    private function checkMailingCompletion() {
        $query = "SELECT COUNT(*) as pending_count 
              FROM " . $this->user_table . " 
              WHERE mailing_id = :mailing_id 
              AND status = 'pending'";

        $stmt = $this->conn->prepare($query);
        $stmt->bindParam(":mailing_id", $this->id);
        $stmt->execute();

        $result = $stmt->fetch(PDO::FETCH_ASSOC);

        if($result['pending_count'] == 0) {
            // Все сообщения отправлены, завершаем рассылку
            $this->completeMailing();
        } else {
            // Продолжаем обработку следующей партии через небольшую паузу
            // Это предотвращает превышение лимитов времени выполнения
            sleep(1);
            $this->processMailingBatch(100);
        }
    }

    // Принудительная проверка статуса рассылки
    public function checkMailingStatus() {
        $stats = $this->getStats();

        // Если нет pending сообщений, но статус не completed - исправляем статус
        if($stats['pending'] == 0 && $stats['total'] > 0) {
            $query = "SELECT status FROM " . $this->table_name . " WHERE id = :id";
            $stmt = $this->conn->prepare($query);
            $stmt->bindParam(":id", $this->id);
            $stmt->execute();
            $mailing_data = $stmt->fetch(PDO::FETCH_ASSOC);

            if($mailing_data['status'] != 'completed') {
                $this->completeMailing();
                return "Mailing status corrected to 'completed'";
            }
        }
        return "Mailing status is correct";
    }

    // Получение статистики по рассылке
    public function getStats() {
        $query = "SELECT 
                    COUNT(*) as total,
                    SUM(CASE WHEN status = 'sent' THEN 1 ELSE 0 END) as sent,
                    SUM(CASE WHEN status = 'failed' THEN 1 ELSE 0 END) as failed,
                    SUM(CASE WHEN status = 'pending' THEN 1 ELSE 0 END) as pending
                  FROM " . $this->user_table . " 
                  WHERE mailing_id = :mailing_id";

        $stmt = $this->conn->prepare($query);
        $stmt->bindParam(":mailing_id", $this->id);
        $stmt->execute();

        return $stmt->fetch(PDO::FETCH_ASSOC);
    }

    // Продолжение прерванной рассылки
    public function resumeMailing($batch_size = 100) {
        // Проверяем, что рассылка существует и не завершена
        $query = "SELECT status FROM " . $this->table_name . " 
              WHERE id = :id AND status IN ('processing', 'pending')";

        $stmt = $this->conn->prepare($query);
        $stmt->bindParam(":id", $this->id);
        $stmt->execute();

        if($stmt->rowCount() > 0) {
            // Обновляем статус на processing если он был pending
            $query = "UPDATE " . $this->table_name . " 
                  SET status = 'processing', started_at = COALESCE(started_at, NOW()) 
                  WHERE id = :id";

            $stmt = $this->conn->prepare($query);
            $stmt->bindParam(":id", $this->id);
            $stmt->execute();

            // Продолжаем обработку
            $this->processMailingBatch($batch_size);
            return true;
        }
        return false;
    }
}


