# 🗳️ Secure Online Voting System

A full-stack web application for running online elections, built for CSE299 (Junior Design Project) at North South University.

**Team Group Circuit:** Minhajul Hoque (Team Lead, Backend) | Husain Kabir Sifat (Frontend, UI/UX) | Bibak Saha (Database, Security)

> This is an academic project. It has not had a professional security audit and is not intended for real public elections.

---

## ✨ Features

- **Voters:** registration, email OTP verification, vote casting with a receipt, published results
- **Admins:** four roles, election lifecycle (draft, active, paused, closed), voter approval, flagging and bans, audit logs
- **Candidates:** portal login with passcode and email OTP, campaign posts with images

## 🛠️ Tech Stack

| Layer | Technology |
|-------|-----------|
| Frontend | HTML5, CSS3, JavaScript (Fetch API) |
| Backend | PHP 8 |
| Database | MySQL / MariaDB via PDO |
| Email OTP | PHPMailer with Gmail SMTP |
| Encryption | AES-256-CBC (OpenSSL), bcrypt, SHA-256 |

## 📁 Project Structure

```
voting-system/
├── index.php                  Voter login and registration
├── create_admin.php           Creates the first super admin
├── database/secure_voting.sql Database structure
├── backend/
│   ├── config.php             Database and app settings
│   ├── secrets.example.php    Template for secrets.php
│   ├── auth/                  Login, registration, sessions, audit log
│   ├── otp/                   Voter email OTP
│   ├── api/                   Voting, results, candidates, users, profiles
│   └── admin/                 Election management
├── pages/                     Voter, admin, candidate and password pages
├── public/                    CSS, JavaScript, uploads
└── PHPMailer/                 Email library
```

## ⚙️ Setup

**Requirements:** XAMPP (Apache, MySQL, PHP 8.0+) and a Gmail account with an app password.

1. Copy the project to `htdocs/voting-system`. The folder must be named `voting-system`.
2. In phpMyAdmin, create a database called `secure_voting` and import `database/secure_voting.sql`.
3. Copy `backend/secrets.example.php` to `backend/secrets.php` and fill in your own values.
4. Open `http://localhost/voting-system/create_admin.php` once to create the admin, then delete `create_admin.php` from your server.
5. Open the app:

| Page | URL |
|------|-----|
| Voter | `http://localhost/voting-system/` |
| Admin | `http://localhost/voting-system/pages/admin/login.php` |
| Candidate | `http://localhost/voting-system/pages/candidate/login.php` |

The admin username is `admin`, and the password is the `ADMIN_PASS` you set in `secrets.php`.

## 🔐 Security

| Area | Implementation |
|------|----------------|
| Passwords | bcrypt, cost 12 |
| Votes | AES-256-CBC with a random IV |
| Duplicate votes | SHA-256 voter token with a unique database constraint |
| Voter privacy | Voter IDs are not stored in the votes table |
| Audit log | Each entry stores the SHA-256 hash of the previous one |
| Database access | PDO prepared statements |
| Access control | Role checks for four admin roles |

