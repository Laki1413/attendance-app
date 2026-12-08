# COACHTECH 勤怠管理アプリ

## 概要

ユーザーの出退勤・休憩時間を記録し、勤怠情報の確認や修正申請を行えるWebアプリケーションです。
管理者はスタッフの勤怠情報の確認・修正や、修正申請の承認を行えます。

応用機能として、メール認証、CSV出力、勤怠レポート、勤怠管理APIを実装しています。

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

`.env` の以下の項目を設定してください。

```env
DB_CONNECTION=mysql
DB_HOST=mysql
DB_PORT=3306
DB_DATABASE=laravel
DB_USERNAME=sail
DB_PASSWORD=password

MAIL_MAILER=smtp
MAIL_HOST=mailpit
MAIL_PORT=1025
```

4. Laravel Sailを起動

```bash
./vendor/bin/sail up -d --build
```

※ MySQLは、OSやCPUアーキテクチャによって起動しない場合があるため、それぞれのPC環境に合わせて `compose.yaml` ファイルを編集してください。

### Laravel環境構築

1. アプリケーションキーを生成

```bash
./vendor/bin/sail artisan key:generate
```

2. マイグレーションとシーディングを実行

```bash
./vendor/bin/sail artisan migrate --seed
```

3. npmパッケージをインストール

```bash
./vendor/bin/sail npm install
```

4. Vite開発サーバーを起動

```bash
./vendor/bin/sail npm run dev
```

※ 動作確認中はVite開発サーバーを起動したままにしてください。

## 使用技術（実行環境）

- PHP 8.2.36
- Laravel 10.50.3
- MySQL 8.4.9 / phpMyAdmin
- Laravel Fortify 1.36.2 / Laravel Sanctum 3.3.3
- Docker / Docker Compose / Laravel Sail 1.68.0
- Vite 5.4.21
- PHPUnit 10.5.65
- Mailpit

## ER図

![ER図](docs/er-diagram.png)

## URL

- 会員登録画面：http://localhost/register
- 一般ユーザーログイン画面：http://localhost/login
- 管理者ログイン画面：http://localhost/admin/login
- phpMyAdmin：http://localhost:8080/
- Mailpit：http://localhost:8025/

## ログイン情報

### 管理者ユーザー

| メールアドレス    | パスワード |
| ----------------- | ---------- |
| user3@example.com | password   |

### 一般ユーザー

| メールアドレス    | パスワード |
| ----------------- | ---------- |
| user1@example.com | password   |
| user2@example.com | password   |

※ 初期ユーザーはメール認証済みです。新規会員登録時の認証メールはMailpitで確認できます。

## APIエンドポイント

| HTTPメソッド | エンドポイント                  | 説明           | 認証 |
| ------------ | ------------------------------- | -------------- | ---- |
| GET          | /api/v1/attendance-records      | 勤怠一覧の取得 | 不要 |
| GET          | /api/v1/attendance-records/{id} | 勤怠詳細の取得 | 不要 |
| POST         | /api/v1/attendance-records      | 勤怠情報の登録 | 必須 |
| PUT / PATCH  | /api/v1/attendance-records/{id} | 勤怠情報の更新 | 必須 |
| DELETE       | /api/v1/attendance-records/{id} | 勤怠情報の削除 | 必須 |

登録・更新・削除にはLaravel Sanctumによる認証が必要です。
一般ユーザーは自身の勤怠情報のみ更新・削除でき、管理者は他のユーザーの勤怠情報も更新・削除できます。

## 提供フロントエンドファイルの変更点

機能要件・画面設計への準拠および表示上の問題を解消するため、提供されたBlade・CSSファイルに以下の変更を加えています。

### Blade

| ファイル                                                   | 変更内容                                                                                |
| ---------------------------------------------------------- | --------------------------------------------------------------------------------------- |
| `user-detail.blade.php`                                    | FN027に準拠した承認待ちメッセージへの修正、および承認状態に応じたメッセージ表示への変更 |
| `user-detail.blade.php` / `user-attendance-list.blade.php` | 画面設計（PG05）に準拠したリンク先の修正                                                |
| `admin-attendance-list.blade.php`                          | 画面設計（PG09）に準拠したリンク先の修正                                                |
| `staff-attendance-list.blade.php`                          | 詳細リンクの遷移先を管理者用勤怠詳細画面に変更                                          |

### CSS

| ファイル                                                                               | 変更内容                                                         |
| -------------------------------------------------------------------------------------- | ---------------------------------------------------------------- |
| `common.css`                                                                           | タブレット表示時のヘッダー設定を追加                             |
| `attendance-register.css`                                                              | タブレット表示時の高さ設定を追加                                 |
| `user-attendance-list.css` / `admin-attendance-list.css` / `staff-attendance-list.css` | Viteに対応するため、矢印・カレンダーアイコンの画像参照パスを修正 |
| `admin-detail.css`                                                                     | 名前欄の幅を調整                                                 |
| `admin-application-detail.css`                                                         | 名前欄の幅およびGridの列幅を調整                                 |

## 作成者

ウォング　愛美
