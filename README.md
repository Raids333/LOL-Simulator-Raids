# LOL Simulator 2026

Ứng dụng web mô phỏng toàn bộ mùa giải **Liên Minh Huyền Thoại 2026** (Laravel 13 + Vite + Tailwind CSS v4), hỗ trợ mô phỏng từng giai đoạn hoặc cả mùa giải theo seed tái lập, thống kê Monte Carlo quy mô lớn (100 – 10.000 mùa giải) qua Queue Job, quản lý đội tuyển/tuyển thủ và xem lịch sử trận đấu chi tiết.

## Yêu cầu hệ thống

- **PHP** `^8.3` (kèm `pdo_mysql` hoặc `pdo_sqlite`)
- **Composer** `^2.x`
- **Node.js** `^20+` & **npm**
- **MySQL 8.x / MariaDB 10.3+** (hoặc **SQLite 3** cho môi trường dev/test)

## Cài đặt

```bash
# 1. Cài dependencies
composer install
npm install

# 2. Tạo file .env từ mẫu và sinh APP_KEY
cp .env.example .env
php artisan key:generate

# 3. Chạy migration (16 bảng + view + indexes) và seed dữ liệu chuẩn
php artisan migrate --seed

# 4. Build frontend assets (CSS/JS)
npm run build
```

> Nếu dùng SQL thuần trên phpMyAdmin/MySQL CLI, có thể import lần lượt:
> 1. `database/sql/schema.sql`
> 2. `database/sql/seed.sql`

## Chạy ứng dụng & Queue Worker

```bash
# Server phát triển
php artisan serve

# Queue worker để xử lý Monte Carlo chạy nền
php artisan queue:work --timeout=1800
```

## Xác thực & Phân quyền

- Người dùng chưa đăng nhập (`guest`) và tài khoản thường (`user`) có thể xem tổng quan, giải khu vực, giải quốc tế, lịch sử trận đấu, so sánh đội và thống kê Monte Carlo.
- Các thao tác thay đổi dữ liệu (tạo/chạy/xóa mô phỏng, chạy Monte Carlo, sửa rating đội, thêm/sửa/xóa tuyển thủ) yêu cầu đăng nhập với quyền **`admin`**.
- Tài khoản quản trị mặc định do `LolSimulatorSeeder` tạo:
  - **Email:** `admin@lol-simulator.local`
  - **Mật khẩu:** `password` *(nên đổi ngay trong môi trường production)*

## Lệnh CLI hữu ích

```bash
# Mô phỏng 1 mùa giải với seed cố định
php artisan lol:simulate --seed=202601

# Chạy Monte Carlo 1.000 mùa giải và lưu kết quả theo đợt (monte_carlo_runs / monte_carlo_results)
php artisan lol:simulate --monte-carlo=1000 --seed=100000
```

## Kiểm thử

```bash
# Chạy toàn bộ test (có thể dùng SQLite in-memory)
php artisan test
```

## Tài liệu chi tiết

- [Thể thức & Dữ liệu Mùa giải 2026](docs/SEASON_2026_FORMAT.md)
- [Schema SQL](database/sql/schema.sql) | [Seed SQL](database/sql/seed.sql)
