# COACHTECH 勤怠管理アプリ

## 概要

ユーザーの出退勤・休憩時間を記録し、勤怠情報の確認や修正申請を行えるWebアプリケーションです。
管理者はスタッフの勤怠情報の確認・修正や、修正申請の承認を行えます。

## 環境構築

### Dockerビルド

1. リポジトリをクローン

```bash
git clone https://github.com/Laki1413/attendance-app.git
cd attendance-app
```

2. PHP依存パッケージをインストール

```bash
docker run --rm \
    -u "$(id -u):$(id -g)" \
    -v "$(pwd):/var/www/html" \
    -w /var/www/html \
    -e COMPOSER_CACHE_DIR=/tmp/composer_cache \
    laravelsail/php82-composer:latest \
    composer install
```

3. `.env` ファイルを作成

```bash
cp .env.example .env
```

`.env` のデータベース設定

```text
DB_CONNECTION=mysql
DB_HOST=mysql
DB_PORT=3306
DB_DATABASE=laravel
DB_USERNAME=sail
DB_PASSWORD=password
```

メール設定

```text
MAIL_MAILER=smtp
MAIL_HOST=mailpit
MAIL_PORT=1025
```

4. Laravel Sailを起動

```bash
./vendor/bin/sail up -d
```

### Laravel環境構築

1. アプリケーションキーを生成

```bash
./vendor/bin/sail artisan key:generate
```

2. マイグレーションと初期データを実行

```bash
./vendor/bin/sail artisan migrate --seed
```

3. NPMパッケージをインストール

```bash
./vendor/bin/sail npm install
```

4. Vite開発サーバーを起動（起動したまま）

```bash
./vendor/bin/sail npm run dev
```

## 使用技術

- PHP
- Laravel 10
- MySQL
- phpMyAdmin
- Docker / Laravel Sail
- Mailpit
- Vite

## ER図

```mermaid
erDiagram
    users {
        bigint id PK
        varchar name
        varchar email UK
        timestamp email_verified_at
        varchar password
        tinyint admin_status
        varchar remember_token
        timestamp created_at
        timestamp updated_at
    }

    attendance_records {
        bigint id PK
        bigint user_id FK
        date date
        time clock_in
        time clock_out
        varchar comment
        timestamp created_at
        timestamp updated_at
    }

    attendance_breaks {
        bigint id PK
        bigint attendance_record_id FK
        time break_in
        time break_out
        timestamp created_at
        timestamp updated_at
    }

    attendance_requests {
        bigint id PK
        bigint attendance_record_id FK
        time clock_in
        time clock_out
        varchar comment
        varchar approval_status
        timestamp created_at
        timestamp updated_at
    }

    attendance_request_breaks {
        bigint id PK
        bigint attendance_request_id FK
        bigint attendance_break_id FK
        time break_in
        time break_out
        timestamp created_at
        timestamp updated_at
    }

    users ||--o{ attendance_records : has
    attendance_records ||--o{ attendance_breaks : has
    attendance_records ||--o{ attendance_requests : has
    attendance_requests ||--o{ attendance_request_breaks : has
    attendance_breaks o|--o{ attendance_request_breaks : references
```

## URL

- アプリケーション：http://localhost/
- phpMyAdmin：http://localhost:8080/
- Mailpit：http://localhost:8025/

## ログイン情報

### 管理者ユーザー

- メールアドレス：未設定
- パスワード：未設定

### 一般ユーザー

- メールアドレス：未設定
- パスワード：未設定

## 作成者

ウォング　愛美
