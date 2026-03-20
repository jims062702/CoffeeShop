# BrewHaus Coffee Shop — Installation Guide

## Requirements
- PHP 7.4+ (Recommended: PHP 8.1+)
- MySQL 5.7+ / MariaDB 10.4+
- Apache with mod_rewrite enabled
- Optional: Composer (for PHPMailer)

---

## Step 1 — Upload Files
Upload the entire `brewhaus/` folder to your web server's public root
(e.g., `htdocs/brewhaus/` or `public_html/brewhaus/`).

---

## Step 2 — Create Database
1. Open phpMyAdmin (or MySQL client)
2. Create a new database named `brewhaus`
3. Import the file: `brewhaus/install/database.sql`

---

## Step 3 — Configure Settings
Edit `brewhaus/config/db.php`:

```php
define('DB_HOST', 'localhost');
define('DB_USER', 'your_db_username');
define('DB_PASS', 'your_db_password');
define('DB_NAME', 'brewhaus');
define('APP_URL', 'http://yourdomain.com/brewhaus');

// Mail settings (for OTP emails)
define('MAIL_USER', 'your_gmail@gmail.com');
define('MAIL_PASS', 'your_gmail_app_password');
```

---

## Step 4 — Create Upload Folders
Make sure these directories exist and are writable (chmod 755):
```
brewhaus/uploads/products/
brewhaus/uploads/carousel/
brewhaus/uploads/proofs/
brewhaus/uploads/avatars/
```

---

## Step 5 — Default Login Credentials

| Role    | Email                   | Password    |
|---------|-------------------------|-------------|
| Owner   | owner@brewhaus.ph       | Admin@1234  |
| Cashier | cashier@brewhaus.ph     | Admin@1234  |

⚠️ IMPORTANT: Change these passwords immediately after first login!

---

## Step 6 — Access the System

| Page           | URL                              |
|----------------|----------------------------------|
| Homepage       | http://yoursite.com/brewhaus/    |
| Customer Login | /brewhaus/auth/login.php         |
| Cashier Login  | /brewhaus/auth/login.php?role=cashier |
| Owner Login    | /brewhaus/auth/login.php?role=owner |
| Owner Panel    | /brewhaus/owner/dashboard.php    |
| Cashier Panel  | /brewhaus/cashier/dashboard.php  |

---

## Payment Gateway Setup

### GCash / PayMaya (Maya Business)
1. Sign up at https://business.maya.ph
2. Get sandbox API keys for testing
3. Update `config/db.php`:
```php
define('PAYMAYA_PUBLIC_KEY', 'pk-your-key');
define('PAYMAYA_SECRET_KEY', 'sk-your-key');
```
4. Edit `customer/checkout.php` to integrate actual API calls

### Production Checklist
- [ ] Set APP_URL to your live domain
- [ ] Use live payment API keys (not sandbox)
- [ ] Set up SSL (HTTPS)
- [ ] Configure PHPMailer for real OTP emails
- [ ] Change default passwords
- [ ] Set file permissions correctly

---

## Email OTP Setup (PHPMailer)
Install PHPMailer via Composer:
```bash
composer require phpmailer/phpmailer
```
Or download from: https://github.com/PHPMailer/PHPMailer

For Gmail: Enable 2FA and create an App Password at:
https://myaccount.google.com/apppasswords

---

## File Structure
```
brewhaus/
├── index.php              ← Landing page
├── config/
│   └── db.php             ← Database + config
├── assets/
│   └── css/main.css       ← All styles
├── auth/
│   ├── login.php          ← Login (all roles)
│   ├── register.php       ← Customer registration
│   ├── verify_otp.php     ← Email OTP
│   └── logout.php
├── customer/
│   ├── cart.php
│   ├── checkout.php
│   ├── orders.php
│   ├── favorites.php
│   └── profile.php
├── cashier/
│   ├── dashboard.php
│   ├── orders.php
│   ├── stocks.php
│   └── reports.php
├── owner/
│   ├── dashboard.php
│   ├── reviews.php
│   ├── staff.php
│   ├── settings.php
│   └── reports.php
├── api/
│   ├── cart.php
│   ├── notifications.php
│   └── favorites.php
├── includes/
│   ├── nav_customer.php
│   ├── sidebar_cashier.php
│   └── sidebar_owner.php
├── uploads/               ← User-uploaded files
└── install/
    └── database.sql       ← Run this first!
```

---

## Support
For customizations or issues, refer to the codebase comments.
All pages use consistent PHP sessions, PDO prepared statements,
and the shared `config/db.php` helper functions.
