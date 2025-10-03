<?php
header("Content-Type: application/json; charset=UTF-8");
header("Access-Control-Allow-Origin: *");
header("Access-Control-Allow-Methods: GET, POST, PUT, DELETE");
header("Access-Control-Allow-Headers: Content-Type, Access-Control-Allow-Headers, Authorization, X-Requested-With");

// Подключение конфигурации и моделей
include_once 'config/database.php';
include_once 'models/User.php';
include_once 'models/Mailing.php';

// Создание подключения к БД
$database = new Database();
$db = $database->getConnection();

// Получение метода запроса
$method = $_SERVER['REQUEST_METHOD'];

// Получение пути запроса
$path = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
$request = array_filter(explode('/', $path));
$request = array_values($request);

// Удаляем базовый путь если нужно (например, если скрипт в папке)
$script_name = explode('/', $_SERVER['SCRIPT_NAME']);
foreach ($script_name as $part) {
    if ($part === reset($request)) {
        array_shift($request);
    }
}

$input = json_decode(file_get_contents('php://input'), true);
// Маршрутизация
switch($method) {
    case 'GET':
        handleGetRequest($request, $db);
        break;
    case 'POST':
        handlePostRequest($request, $db, $input);
        break;
    default:
        http_response_code(405);
        echo json_encode(array("message" => "Method not allowed"));
        break;
}

function handleGetRequest($request, $db) {
    if(empty($request[0])) {
        // Получение списка пользователей
        $user = new User($db);
        $stmt = $user->readAll();
        $users = $stmt->fetchAll(PDO::FETCH_ASSOC);

        echo json_encode(array(
            "status" => "success",
            "data" => $users,
            "count" => count($users)
        ));
    } elseif($request[0] == 'mailings') {
        // Получение списка рассылок
        $mailing = new Mailing($db);
        $stmt = $mailing->readAll();
        $mailings = $stmt->fetchAll(PDO::FETCH_ASSOC);

        // Добавляем статистику для каждой рассылки
        foreach($mailings as &$mail) {
            $mailing->id = $mail['id'];
            $mail['stats'] = $mailing->getStats();
        }

        echo json_encode(array(
            "status" => "success",
            "data" => $mailings,
            "count" => count($mailings)
        ));
    } elseif($request[0] == 'mailing' && !empty($request[1])) {
        if(isset($request[2]) && $request[2] == 'check-status') {
            // Принудительная проверка статуса рассылки
            $mailing = new Mailing($db);
            $mailing->id = $request[1];
            $mailing->checkMailingStatus();
            $stats = $mailing->getStats();

            echo json_encode(array(
                "status" => "success",
                "message" => "Mailing status checked",
                "data" => $stats
            ));
        } else {
            // Получение статистики конкретной рассылки
            $mailing = new Mailing($db);
            $mailing->id = $request[1];
            $stats = $mailing->getStats();

            echo json_encode(array(
                "status" => "success",
                "data" => $stats
            ));
        }
    } else {
        http_response_code(404);
        echo json_encode(array("status" => "error", "message" => "Endpoint not found"));
    }
}

function handlePostRequest($request, $db, $input) {
    if(empty($request[0])) {
        // Загрузка CSV файла
        handleCSVUpload($db);
    } elseif($request[0] == 'mailing') {
        // Создание новой рассылки
        if(!empty($input['name']) && !empty($input['message'])) {
            $mailing = new Mailing($db);
            $mailing->name = $input['name'];
            $mailing->message = $input['message'];

            if($mailing->create()) {
                echo json_encode(array(
                    "status" => "success",
                    "message" => "Mailing created successfully",
                    "mailing_id" => $mailing->id
                ));
            } else {
                http_response_code(500);
                echo json_encode(array("status" => "error", "message" => "Failed to create mailing"));
            }
        } else {
            http_response_code(400);
            echo json_encode(array("status" => "error", "message" => "Name and message are required"));
        }
    } elseif($request[0] == 'start-mailing' && !empty($input['mailing_id'])) {
        // Запуск новой рассылки
        $mailing = new Mailing($db);
        $mailing->id = $input['mailing_id'];

        if($mailing->startMailing()) {
            echo json_encode(array(
                "status" => "success",
                "message" => "Mailing started successfully"
            ));
        } else {
            http_response_code(500);
            echo json_encode(array("status" => "error", "message" => "Failed to start mailing"));
        }
    } elseif($request[0] == 'resume-mailing' && !empty($input['mailing_id'])) {
        // Продолжение прерванной рассылки
        $mailing = new Mailing($db);
        $mailing->id = $input['mailing_id'];

        if($mailing->resumeMailing()) {
            echo json_encode(array(
                "status" => "success",
                "message" => "Mailing resumed successfully"
            ));
        } else {
            http_response_code(500);
            echo json_encode(array("status" => "error", "message" => "Failed to resume mailing"));
        }
    } else {
        http_response_code(404);
        echo json_encode(array("status" => "error", "message" => "Endpoint not found"));
    }
}

function handleCSVUpload($db) {
    if(isset($_FILES['csv_file']) && $_FILES['csv_file']['error'] == UPLOAD_ERR_OK) {
        $file_tmp_path = $_FILES['csv_file']['tmp_name'];
        $file_name = $_FILES['csv_file']['name'];

        // Проверяем расширение файла
        $file_extension = strtolower(pathinfo($file_name, PATHINFO_EXTENSION));
        if($file_extension != 'csv') {
            http_response_code(400);
            echo json_encode(array("status" => "error", "message" => "Only CSV files are allowed"));
            return;
        }

        // Обрабатываем CSV файл
        if(($handle = fopen($file_tmp_path, "r")) !== FALSE) {
            $user = new User($db);
            $imported = 0;
            $skipped = 0;
            $errors = 0;

            while(($data = fgetcsv($handle, null, ",", '"', "\\")) !== FALSE) {
                // Очистка и валидация данных
                $data = explode(",", $data[0]);
                $number = trim($data[0]);
                $name = trim($data[1]);

                // Пропускаем пустые строки
                if(empty($number) || empty($name)) {
                    $skipped++;
                    continue;
                }

                // Проверяем существование пользователя
                $user->number = $number;
                $user->name = $name;

                if(!$user->exists()) {
                    if($user->create()) {
                        $imported++;
                    } else {
                        $errors++;
                    }
                } else {
                    $skipped++;
                }
            }
            fclose($handle);

            echo json_encode(array(
                "status" => "success",
                "message" => "CSV file processed successfully",
                "imported" => $imported,
                "skipped" => $skipped,
                "errors" => $errors
            ));
        } else {
            http_response_code(500);
            echo json_encode(array("status" => "error", "message" => "Failed to open CSV file"));
        }
    } else {
        $error_message = "No file uploaded";
        if(isset($_FILES['csv_file']['error'])) {
            switch($_FILES['csv_file']['error']) {
                case UPLOAD_ERR_INI_SIZE:
                    $error_message = "File too large (server limit)";
                    break;
                case UPLOAD_ERR_FORM_SIZE:
                    $error_message = "File too large (form limit)";
                    break;
                case UPLOAD_ERR_PARTIAL:
                    $error_message = "File upload was partial";
                    break;
                case UPLOAD_ERR_NO_FILE:
                    $error_message = "No file uploaded";
                    break;
                case UPLOAD_ERR_NO_TMP_DIR:
                    $error_message = "Missing temporary folder";
                    break;
                case UPLOAD_ERR_CANT_WRITE:
                    $error_message = "Failed to write to disk";
                    break;
                case UPLOAD_ERR_EXTENSION:
                    $error_message = "File upload stopped by extension";
                    break;
            }
        }

        http_response_code(400);
        echo json_encode(array("status" => "error", "message" => $error_message));
    }
}
