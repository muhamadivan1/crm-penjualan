# Daftar Rute

Semua rute (kecuali login) membutuhkan sesi login. Kolom **Peran**: `S` = sales, `M` = manajer. Izin per data dicek Policy (mis. sales hanya deal miliknya).

## Autentikasi & umum

| Method | URI                       | Nama                     | Peran |
| ------ | ------------------------- | ------------------------ | ----- |
| GET    | `/login`                  | `login`                  | tamu  |
| POST   | `/login`                  | `login.store` (throttle) | tamu  |
| POST   | `/logout`                 | `logout`                 | S M   |
| GET    | `/`                       | `dashboard`              | S M   |
| GET    | `/notifications`          | `notifications.index`    | S M   |
| POST   | `/notifications/read-all` | `notifications.read-all` | S M   |
| GET    | `/notifications/{id}`     | `notifications.open`     | S M   |
| GET    | `/profile`                | `profile.edit`           | S M   |
| PUT    | `/profile/password`       | `profile.password`       | S M   |

## Pelanggan & kontak

| Method | URI                              | Nama               | Peran / Policy                    |
| ------ | -------------------------------- | ------------------ | --------------------------------- |
| GET    | `/customers`                     | `customers.index`  | S M                               |
| GET    | `/customers/create`              | `customers.create` | S M                               |
| POST   | `/customers`                     | `customers.store`  | S M (sales otomatis jadi pemilik) |
| GET    | `/customers/{customer}`          | `customers.show`   | S M                               |
| GET    | `/customers/{customer}/edit`     | `customers.edit`   | pemilik akun, M                   |
| PUT    | `/customers/{customer}`          | `customers.update` | pemilik akun, M                   |
| POST   | `/customers/{customer}/contacts` | `contacts.store`   | pemilik akun, M                   |
| PUT    | `/contacts/{contact}`            | `contacts.update`  | pemilik akun, M                   |
| DELETE | `/contacts/{contact}`            | `contacts.destroy` | pemilik akun, M                   |

## Deal

| Method | URI                      | Nama             | Peran / Policy                                                   |
| ------ | ------------------------ | ---------------- | ---------------------------------------------------------------- |
| GET    | `/pipeline`              | `deals.board`    | S M (sales: miliknya)                                            |
| GET    | `/deals`                 | `deals.index`    | S M                                                              |
| GET    | `/deals/create`          | `deals.create`   | S M                                                              |
| POST   | `/deals`                 | `deals.store`    | S M (`owner_id` hanya untuk manajer)                             |
| GET    | `/deals/{deal}`          | `deals.show`     | `DealPolicy::view`                                               |
| GET    | `/deals/{deal}/edit`     | `deals.edit`     | `DealPolicy::update`                                             |
| PUT    | `/deals/{deal}`          | `deals.update`   | `DealPolicy::update`                                             |
| POST   | `/deals/{deal}/stage`    | `deals.stage`    | `update`; body: `stage`, `lock_version`, `lost_reason?`, `note?` |
| POST   | `/deals/{deal}/reopen`   | `deals.reopen`   | `DealPolicy::reopen` (M)                                         |
| POST   | `/deals/{deal}/reassign` | `deals.reassign` | `DealPolicy::reassign` (M)                                       |

## Penawaran

| Method | URI                                 | Nama                   | Peran / Policy                                |
| ------ | ----------------------------------- | ---------------------- | --------------------------------------------- |
| GET    | `/quotations`                       | `quotations.index`     | S M                                           |
| GET    | `/deals/{deal}/quotations/create`   | `quotations.create`    | `DealPolicy::update`                          |
| POST   | `/deals/{deal}/quotations`          | `quotations.store`     | `DealPolicy::update`; `and_submit` opsional   |
| GET    | `/quotations/{quotation}`           | `quotations.show`      | `QuotationPolicy::view`                       |
| GET    | `/quotations/{quotation}/print`     | `quotations.print`     | `QuotationPolicy::view`                       |
| GET    | `/quotations/{quotation}/edit`      | `quotations.edit`      | `update` + status draf                        |
| PUT    | `/quotations/{quotation}`           | `quotations.update`    | `update` + status draf                        |
| POST   | `/quotations/{quotation}/submit`    | `quotations.submit`    | `update`                                      |
| POST   | `/quotations/{quotation}/approve`   | `quotations.approve`   | `QuotationPolicy::approve` (M, bukan pembuat) |
| POST   | `/quotations/{quotation}/return`    | `quotations.return`    | `approve`; body: `note`                       |
| POST   | `/quotations/{quotation}/send`      | `quotations.send`      | `update`                                      |
| POST   | `/quotations/{quotation}/accept`    | `quotations.accept`    | `update`                                      |
| POST   | `/quotations/{quotation}/reject`    | `quotations.reject`    | `update`; body: `note`                        |
| POST   | `/quotations/{quotation}/cancel`    | `quotations.cancel`    | `update`                                      |
| POST   | `/quotations/{quotation}/duplicate` | `quotations.duplicate` | `update`                                      |

## Aktivitas, produk, manajer

| Method | URI                               | Nama                  | Peran                 |
| ------ | --------------------------------- | --------------------- | --------------------- |
| GET    | `/activities`                     | `activities.index`    | S M (`?tab=overdue    | today | upcoming | done`) |
| POST   | `/activities`                     | `activities.store`    | S M                   |
| PUT    | `/activities/{activity}`          | `activities.update`   | pemilik, M            |
| POST   | `/activities/{activity}/complete` | `activities.complete` | pemilik, M            |
| GET    | `/products`                       | `products.index`      | S M                   |
| POST   | `/products`                       | `products.store`      | M                     |
| PUT    | `/products/{product}`             | `products.update`     | M                     |
| GET    | `/targets`                        | `targets.index`       | M (`?period=YYYY-MM`) |
| PUT    | `/targets`                        | `targets.update`      | M                     |
| GET    | `/reports`                        | `reports.index`       | M (`?from&to`)        |
| GET    | `/reports/deals.csv`              | `reports.deals`       | M                     |
| GET    | `/admin/users`                    | `admin.users.index`   | M                     |
| POST   | `/admin/users`                    | `admin.users.store`   | M                     |
| PUT    | `/admin/users/{user}`             | `admin.users.update`  | M                     |

## Command

| Command                     | Fungsi                                               |
| --------------------------- | ---------------------------------------------------- |
| `quotations:expire`         | Menandai penawaran lewat masa berlaku                |
| `activities:remind-overdue` | Notifikasi ringkas follow-up terlambat per sales     |
| `demo:export {path?}`       | Ekspor database ke `resources/js/demo/snapshot.json` |
