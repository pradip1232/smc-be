# SMC (Shree Mahaveer Collections) — Backend API & Payment Integration

PHP + MySQL (PDO) backend APIs, admin management endpoints, storefront endpoints, PDF invoice generation, and PhonePe payment gateway integration for **Shree Mahaveer Collections (SMC)**.

---

## Tech Stack & Dependencies

- **Runtime**: PHP (XAMPP / Apache) with `pdo_mysql`, `curl`, `openssl`, `gd`, `mbstring`
- **Database**: MySQL / MariaDB via PDO (`db/db_con.php`)
- **Composer Packages** (`composer.json`):
  - `mpdf/mpdf` (`^8.3`) — PDF shipping label & tax invoice generation (`admin/api/GenerateAdminInvoice.php`)
- **Payment Gateway**: PhonePe PG v2 Checkout APIs (`api-preprod.phonepe.com` sandbox) + PhonePe PHP SDK v2 integration files

---

## Project Structure

```text
smc/
├── composer.json                  # Composer dependencies (mpdf/mpdf ^8.3)
├── composer.lock
├── conn.php                       # Standalone DB creation check script
├── README.md                      # Project documentation (this file)
├── TODO.md                        # Pending tasks for CreateOrderOnline.php & UAT
├── UAT_PHONEPE_TEST.md            # PhonePe UAT cURL testing guide
├── admin.zip                      # Archived admin files
├── db/
│   ├── api_headers.php            # Shared CORS whitelist & JSON headers
│   ├── db_con.php                 # PDO connection, auto-schema init, demo seed, ADMIN_API_TOKEN
│   └── schema.sql                 # Initial SQL schema & stored procedure (usp_get_user_by_email)
├── admin/api/                     # Admin panel endpoints
│   ├── db.php                     # Loads db/api_headers.php & db/db_con.php
│   ├── AdminLogin.php             # Admin login (email or username/name)
│   ├── login.php                  # Legacy admin login (username)
│   ├── DashboardGetTotalCount.php # Dashboard counts & revenue metrics
│   ├── createMainCategory.php     # Create main category + image upload
│   ├── getMainCategories.php      # List / get single main category
│   ├── category.php               # Combined category CRUD (GET/POST/PUT/DELETE)
│   ├── CreateCategory.php         # Create subcategory (SMC-CATE-XXXX) + image upload
│   ├── GetCategory.php            # Get single or paginated categories
│   ├── UpdateCategory.php         # Update category
│   ├── DeleteCategory.php         # Delete category by category_id
│   ├── products.php               # Combined product CRUD + image upload
│   ├── CreateProducts.php         # Create master product (SMC-XXXXX)
│   ├── UpdateProducts.php         # Update master product (multipart/POST)
│   ├── DeleteProducts.php         # Transactional delete product by id
│   ├── GetProducts.php            # Paginated/single products with variants & images
│   ├── CreateProductVariant.php   # Create product variants (PROD_VAR_XXXXX) + images
│   ├── GetProductVariants.php     # List variants & images for a product_id
│   ├── BulkUploadColors.php       # Bulk import colors via CSV
│   ├── getColorsList.php          # Paginated & searchable color list
│   ├── GetColorToProductsVarients.php # Full color list
│   ├── savePincodes.php           # Add single pincode serviceability record
│   ├── BulkUploadPincodes.php     # Bulk import pincodes via CSV + postalpincode.in lookup
│   ├── GetPincodeList.php         # Paginated & filterable pincode list
│   ├── GetOrderDetails.php        # Orders list with card/status filters & action history
│   ├── OrderStatusActions.php     # Approve/reject order & log to order_actions
│   ├── ReadyToDispatch.php        # Mark order_actions record as Ready to Dispatch (RTD)
│   ├── GetShipmentDetails.php     # Paginated & searchable shipments list
│   ├── GenerateAdminInvoice.php   # Generate A4 PDF label + tax invoice (mPDF)
│   ├── getProductDataToReviews.php# Products + variant IDs lookup for reviews
│   ├── saveReviewsAndRating.php   # Save customer or admin product reviews
│   ├── GetAllReviews.php          # Paginated & filterable reviews list
│   ├── UpdateReviewAndRating.php  # Moderate/edit review status, text, and rating
│   ├── AddNewCoupans.php          # Create discount coupon
│   ├── GetCoupanLists.php         # Paginated & searchable coupons list
│   ├── GetResigerteduserList.php  # Paginated user list from users_new
│   ├── GetUsers.php               # Active users list from users_new
│   ├── CreateEmailCampaign.php    # Create draft email campaign + banner upload
│   ├── GetEmailCampaigns.php      # Paginated email campaigns list
│   ├── test.php                   # DB connection check endpoint
│   ├── invoices/                  # Generated PDF invoices (invoice_<order_id>.pdf)
│   └── uploads/                   # Admin uploaded images (MainCategory/, email_banners/, etc.)
├── api/v1/data/                   # Storefront & checkout APIs
│   ├── getMainCategories.php      # Main categories with nested subcategories
│   ├── GetProductList.php         # Storefront product list (products with live variants)
│   ├── GetProductDetails.php      # Single product details, variants, images & review summary
│   ├── GetReviewAndRatings.php    # Active product reviews & average rating
│   ├── checkPincode.php           # 6-digit pincode delivery check
│   ├── CreateOrder.php            # COD-only order creation
│   ├── CreateOrderOnline.php      # ONLINE / COD (shipping charge) order + PhonePe Checkout v2
│   ├── accessToken.php            # PhonePe PG sandbox OAuth token generator
│   ├── phonepe-config.php         # Legacy PhonePe v3 HMAC config & helper
│   ├── phonepe-callback.php       # PhonePe callback handler (verifies X-VERIFY HMAC)
│   ├── phonepe-sdk-config.php     # PhonePe PHP SDK v2 config
│   ├── phonepe-sdk-init.php       # PhonePe StandardCheckoutClient initializer
│   ├── CreateOrderOnline_SDK.php  # SDK-based payment initiation
│   ├── PhonePeStatusCheck_SDK.php # SDK-based order status check
│   ├── PhonePeRefund_SDK.php      # SDK-based refund endpoint
│   └── README_PHONEPE_SDK.md      # Notes on SDK endpoints
├── user/api/                      # Customer account & order APIs
│   ├── db.php                     # Loads db/api_headers.php & db/db_con.php
│   ├── register.php               # Customer registration (users_new)
│   ├── login.php                  # Customer login (users_new)
│   ├── userProfileUpdate.php      # Update user profile (users, via X-USER-ID header)
│   ├── userPasswordUpdate.php     # Update user password (users, via X-USER-ID header)
│   ├── userDashboardTotalCount.php# User profile & totals (users, via X-USER-ID header)
│   ├── SaveUserAddress.php        # Save shipping address (user_addresses)
│   ├── GetUserAddresses.php       # List active addresses for user_id
│   ├── userOrderDetailsList.php   # Customer orders & items with pagination/search/status
│   └── userOrderDetailsList.md    # Legacy placeholder notes
├── payments/                      # Standalone PhonePe PG v2 test & status scripts
│   ├── accessToken.php            # PhonePe PG sandbox OAuth token generator
│   ├── index.php                  # Sample Checkout v2 initiation script
│   ├── pay.php                    # MakePayementSMC() Checkout v2 helper
│   ├── paymentStatus.php          # PhonePe status check & DB update (orders / shipments)
│   └── uat-standardcheckout.php   # StandardCheckoutClient UAT bootstrap sample
├── uploads/products/              # Product & variant image uploads
└── vendor/                        # Composer autoload & dependencies
```

---

## Setup (Local XAMPP)

1. Place the `smc` folder inside XAMPP `htdocs` (e.g., `C:\xampp\htdocs\v1\smc`).
2. Ensure Apache and MySQL are running, and enable PHP extensions in `php.ini`: `pdo_mysql`, `curl`, `openssl`, `gd`, `mbstring`.
3. Configure database credentials in `db/db_con.php` (and `conn.php` if used):
   - Currently configured for `$dbname = "u111746926_smc_school_bag"` with `$username = "u111746926_shreemahaveer"`.
   - For default local XAMPP, update `$username = "root"` and `$password = ""` (commented lines are already present in `db/db_con.php`).
4. `db/db_con.php` automatically creates the database if missing, initializes core tables (`initializeSchema()`), and seeds a demo admin (`admin@schoolbags.local` / `demo123`), 1 category (`SMC-CATE-001`), and 3 sample products (`SMC-PROD-001`..`003`).
   - You can also import `db/schema.sql` in phpMyAdmin if setting up manually.
5. Install Composer dependencies if `vendor/` is absent:
   ```bash
   composer install
   ```

---

## Configuration & Important Notes

### Database Tables Beyond `db/schema.sql`
`db/db_con.php` creates and alters `admins`, `users`, `categories`, `products`, `product_images`, `orders`, and `order_items`. Several endpoints also read/write additional tables that must exist in your database:
- `main_categories`, `product_variants`, `product_reviews`, `colors`, `pincodes`
- `users_new`, `user_addresses`
- `order_actions`, `shipments`, `coupons`, `email_campaigns`

> **Note on `users` vs `users_new`**: `user/api/register.php`, `user/api/login.php`, `user/api/userOrderDetailsList.php`, `admin/api/GetUsers.php`, and `admin/api/GetResigerteduserList.php` use `users_new`, while `user/api/userProfileUpdate.php`, `user/api/userPasswordUpdate.php`, `user/api/userDashboardTotalCount.php`, and `admin/api/DashboardGetTotalCount.php` query `users`.

### CORS & Admin Token Protection
- `db/api_headers.php` enforces a CORS origin allowlist (`http://localhost:5173`, `http://localhost`, `http://127.0.0.1:5173`, `http://127.0.0.1`, `https://shreemahaveercollections.com`). Many newer endpoints also set `Access-Control-Allow-Origin: *` directly.
- `ADMIN_API_TOKEN` is defined in `db/db_con.php` (reads `getenv('ADMIN_API_TOKEN')` or defaults to `'change_me_admin_token'`). `require_admin_token()` checks (`X-ADMIN-TOKEN` header) are currently commented out in `admin/api/category.php`, `CreateCategory.php`, `UpdateCategory.php`, `createMainCategory.php`, and `products.php` for local development.

### PhonePe Configuration
- `api/v1/data/CreateOrderOnline.php` and `payments/` use OAuth + Checkout v2 (`api/v1/data/accessToken.php` / `payments/accessToken.php`) targeting PhonePe sandbox (`https://api-preprod.phonepe.com/apis/pg-sandbox`).
- `api/v1/data/phonepe-config.php` and `api/v1/data/phonepe-sdk-config.php` contain placeholder credentials (`YOUR_MERCHANT_ID`, `YOUR_CLIENT_ID`, etc.) that must be replaced before using `phonepe-callback.php` or the `*_SDK.php` endpoints. Note that the PhonePe PHP SDK package is not listed in `composer.json`.
- See `UAT_PHONEPE_TEST.md` and `api/v1/data/README_PHONEPE_SDK.md` for PhonePe UAT test payloads and SDK endpoint details.

---

## API Endpoints Reference

### 1. Admin APIs (`/admin/api/`)

| Area | Endpoint | Method(s) | Description |
| :--- | :--- | :--- | :--- |
| **Auth / Health** | `AdminLogin.php` | `POST` | Login via `email` or `username`/`name` (`admins` table) |
| | `login.php` | `POST` | Legacy login via `username` |
| | `DashboardGetTotalCount.php` | `GET` | Product, category, user, order & revenue counts (`?startdate=&enddate=`) |
| | `test.php` | `GET` | PDO connection test |
| **Main Categories** | `createMainCategory.php` | `POST` | Create main category (`name`, `description`, `status`, optional `image`) |
| | `getMainCategories.php` | `GET` | List all or single (`?id=`) main categories |
| **Categories** | `category.php` | `GET, POST, PUT, DELETE` | Combined category CRUD |
| | `CreateCategory.php` | `POST` | Create subcategory (`SMC-CATE-XXXX`, optional `image`, `main_category_id`) |
| | `GetCategory.php` | `GET` | Single (`?id=`/`?category_id=`) or paginated (`?page=&limit=`) categories |
| | `UpdateCategory.php` | `PUT` | Update category by `id` or `category_id` |
| | `DeleteCategory.php` | `DELETE` | Delete category by `category_id` |
| **Products & Variants** | `products.php` | `GET, POST, PUT, DELETE` | Combined product CRUD + `images[]` upload |
| | `CreateProducts.php` | `POST` | Create master product (`SMC-XXXXX`) |
| | `UpdateProducts.php` | `POST` | Update master product fields (form-data / `data` JSON) |
| | `DeleteProducts.php` | `DELETE, POST` | Transactional delete by `id` |
| | `GetProducts.php` | `GET` | Single or paginated products with variants & images (`?id=&product_id=&search=&page=&per_page=`) |
| | `CreateProductVariant.php` | `POST` | Create variant(s) (`PROD_VAR_XXXXX`, `sku` required) + image uploads |
| | `GetProductVariants.php` | `GET` | List variants & images by `?product_id=` |
| **Colors** | `BulkUploadColors.php` | `POST` | Upload CSV (`Color name`, `Color code`) into `colors` |
| | `getColorsList.php` | `GET` | Paginated & searchable colors (`?search=&page=&limit=`) |
| | `GetColorToProductsVarients.php` | `GET` | Fetch all colors |
| **Pincodes** | `savePincodes.php` | `POST` | Add single 6-digit pincode record |
| | `BulkUploadPincodes.php` | `POST` | Upload CSV (`Pincode`, optional `Delivery charge`); resolves city/state via `api.postalpincode.in` |
| | `GetPincodeList.php` | `GET` | Paginated & filtered pincodes (`?pincode=&state=&status=&page=&limit=`) |
| **Orders & Shipping** | `GetOrderDetails.php` | `GET` | Orders list + `order_actions` summary (`?status=&startdate=&enddate=&search=&card=&page=&limit=`) |
| | `OrderStatusActions.php` | `POST` | Approve/reject order (`order_id`, `action_type`, `reason`, `admin_id`) |
| | `ReadyToDispatch.php` | `POST` | Mark `order_actions` record as RTD (`is_rtd = 1`) |
| | `GetShipmentDetails.php` | `GET` | Paginated & searchable shipments (`?search=&page=&limit=`) |
| | `GenerateAdminInvoice.php` | `POST` | Generate PDF label + tax invoice (`admin/api/invoices/invoice_<order_id>.pdf`) |
| **Reviews** | `getProductDataToReviews.php` | `GET` | List products with variant IDs |
| | `saveReviewsAndRating.php` | `POST` | Create customer/admin review (`product_id`, `rating`, `review_from`, etc.) |
| | `GetAllReviews.php` | `GET` | Paginated reviews (`?product_id=&variant_id=&status=&page=&limit=`) |
| | `UpdateReviewAndRating.php` | `POST, PUT` | Update review `status`, `updated_text_review`, `updated_rating` |
| **Coupons & Marketing** | `AddNewCoupans.php` | `POST` | Create coupon (`coupon_code`, `discount_percent`, targeting arrays) |
| | `GetCoupanLists.php` | `GET` | Paginated & searchable coupons with summary counts |
| | `CreateEmailCampaign.php` | `POST` | Create draft email campaign + optional `banner_image` upload |
| | `GetEmailCampaigns.php` | `GET` | Paginated & filterable email campaigns |
| **Users** | `GetResigerteduserList.php` | `GET` | Paginated users from `users_new` (`?name=&email=&phone=&page=&per_page=`) |
| | `GetUsers.php` | `GET` | Active users from `users_new` (`?search=`) |

### 2. Storefront & Checkout APIs (`/api/v1/data/`)

| Endpoint | Method | Description |
| :--- | :--- | :--- |
| `getMainCategories.php` | `GET` | Main categories with nested subcategories (`?main_category_id=` optional) |
| `GetProductList.php` | `GET` | Products that have at least 1 live variant (`status = 1`), with pagination & search |
| `GetProductDetails.php` | `GET` | Single published product (`?product_id=` or `?id=`) with variants, images & review stats |
| `GetReviewAndRatings.php` | `GET` | Active reviews & average rating for `?product_id=` |
| `checkPincode.php` | `GET` | Serviceability & delivery charge check for 6-digit `?pincode=` |
| `CreateOrder.php` | `POST` | Place COD order (`payment_method: "cod"`) |
| `CreateOrderOnline.php` | `POST` | Create `ONLINE` or `COD` order + PhonePe Checkout v2 redirect URL (COD charges `shipping_cost` online) |
| `phonepe-callback.php` | `POST` | PhonePe webhook/callback handler (`X-VERIFY` HMAC check) |
| `CreateOrderOnline_SDK.php` | `POST` | Initiate PhonePe payment via SDK |
| `PhonePeStatusCheck_SDK.php` | `POST` | Check PhonePe order status via SDK |
| `PhonePeRefund_SDK.php` | `POST` | Issue PhonePe refund via SDK |

### 3. User APIs (`/user/api/`)

| Endpoint | Method | Description |
| :--- | :--- | :--- |
| `register.php` | `POST` | Register customer in `users_new` (`first_name`, `last_name`, `email`, `phone_number`, `password`) |
| `login.php` | `POST` | Authenticate customer (`users_new`) |
| `userProfileUpdate.php` | `PUT` | Update profile fields in `users` (requires `X-USER-ID` header) |
| `userPasswordUpdate.php` | `PUT` | Change password in `users` (requires `X-USER-ID` header) |
| `userDashboardTotalCount.php` | `GET` | Fetch user profile & counts from `users` (requires `X-USER-ID` header) |
| `SaveUserAddress.php` | `POST` | Save address in `user_addresses` (supports `is_default`) |
| `GetUserAddresses.php` | `GET, POST` | Fetch active addresses for `user_id` |
| `userOrderDetailsList.php` | `GET` | Paginated orders + `order_items` by `user_id` or `user_email` (`?search=&status=&page=&limit=`) |

### 4. Payments Utilities (`/payments/`)

- `accessToken.php` — Requests PhonePe sandbox OAuth bearer token.
- `index.php` — Sample Checkout v2 initiation request.
- `pay.php` — Defines `MakePayementSMC($payload)` to initiate PhonePe Checkout v2 and redirect.
- `paymentStatus.php` — Queries PhonePe order status and updates `shipments` (for `COD`) or `orders` (for `ONLINE`).
- `uat-standardcheckout.php` — Sample `StandardCheckoutClient` initialization for `Env::SANDBOX`.
