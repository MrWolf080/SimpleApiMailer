# SimpleApiMailer
Система управления массовыми рассылками с API, реализованная на нативном PHP 8+ и PostgreSQL.

Функциональность
1. Загрузка пользователей из CSV файлов
2. Создание рассылок с текстом сообщений
3. Управление рассылками (запуск, продолжение, отслеживание прогресса)
4. Защита от повторной отправки одних и тех же сообщений
5. Статистика в реальном времени по каждой рассылке

Технологии
* PHP 8.4
* PostgreSQL
* PDO для работы с базой данных
* Docker

Основы работы
1. Запуск контейнеров
```bash
  docker compose up -d
```

2. Перейти на http://localhost:8080 для создания таблиц
3. Использовать следующие апи:
```bash
    # Создание пользователей
    curl -X POST -F "csv_file=@users.csv" http://localhost:8080/api.php
    
    # Создать рассылку
    curl -X POST -H "Content-Type: application/json" -d '{
      "name": "Новогодняя акция",
      "message": "Специальное предложение к Новому Году!"
    }' http://localhost:8080/api.php/mailing
    
    # Запустить рассылку (ID из предыдущего ответа)
    curl -X POST -H "Content-Type: application/json" -d '{
      "mailing_id": 1
    }' http://localhost:8080/api.php/start-mailing
    
    # Проверить все рассылки
    curl -X GET http://localhost:8080/api.php/mailings
    
    # Проверить конкретную рассылку
    curl -X GET http://localhost:8080/api.php/mailing/1
    
    # Продолжить рассылку
    curl -X POST -H "Content-Type: application/json" -d '{
      "mailing_id": 1
    }' http://localhost:8080/api.php/resume-mailing
    
    # Проверить статус
    curl -X GET http://localhost:8080/api.php/mailing/1/check-status
```
