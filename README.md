# Django Girls Community Platform

A community management platform built with PHP and MySQL for the **DCOMP207 Web Programming** final project at Limkokwing University of Creative Technology, Sierra Leone.

It helps a community that teaches women to code manage its members, events, learning materials and mentorship in one place.

> This is a student project. It is not affiliated with or endorsed by Django Girls. The Django Girls logo is used for coursework purposes only and belongs to its owners.

**Live system:** [https://djangogirls.whf.bz](https://djangogirls.whf.bz)

## Features

**Members**
- Registration with a chosen interest list and a learner or mentor type
- Secure login and logout, with automatic logout after 30 minutes of inactivity
- Profile page with a bio, interests and a profile picture upload
- Change password

**Dashboard**
- Personalized greeting, statistics and a getting-started checklist
- Upcoming events and recommendations based on the member's interests
- Training progress and the latest community discussions

**Events and workshops**
- Browse and filter events, register and cancel, with seat limits
- "My events" page that tracks registrations and attendance

**Resources and learning materials**
- Library with search and filters by topic and type
- Mark resources as started or completed, with a progress bar

**Community**
- Discussion board with topics and replies
- Mentorship: learners request a mentor, and mentors accept or decline

**Admin panel**
- Manage members, events and resources
- Record event attendance
- Reports and analytics, with CSV downloads and a print view

## Security

- Passwords stored with `password_hash()` and checked with `password_verify()`
- Prepared statements against SQL injection
- Output escaping against cross-site scripting
- CSRF tokens on every form
- Session hardening: regenerated IDs, HttpOnly cookies, inactivity timeout
- Login attempt limit, upload checks (real file type and size), security headers
- Admin pages check the member's role in the database on every request

## Technologies

PHP 8, MySQL (MariaDB), HTML5, CSS3. No frameworks or third-party libraries.

## Run it on your computer

1. Install [XAMPP](https://www.apachefriends.org/) and start **Apache** and **MySQL**.
2. Copy this project folder into `C:\xampp\htdocs\` and name it `auth-system`.
3. Copy `config.sample.php`, rename the copy to `config.php`, and check the database settings inside.
4. Open `http://localhost/phpmyadmin`, click the **SQL** tab, paste the contents of `database/auth_system.sql` and click **Go**.
5. Open `http://localhost/auth-system/` and create an account.
6. To make your account an admin, run this in the phpMyAdmin SQL tab (use your own email):

```sql
UPDATE users SET role = 'admin' WHERE email = 'you@example.com';
```

## Project structure

```
auth-system/
├── index.php, signup.php, login.php, logout.php   Home and authentication
├── dashboard.php, profile.php, change_password.php
├── events.php, my_events.php                      Events and workshops
├── resources.php                                  Learning library
├── forum.php, topic.php, mentorship.php           Community
├── admin*.php                                     Admin panel and reports
├── includes/                                      Shared header, footer and functions
├── css/                                           Stylesheets
├── images/                                        Logo
├── uploads/                                       Member pictures (not stored in Git)
└── database/auth_system.sql                       Tables and sample content
```

## Group

**Group name:** [Group D BSEM02]

| Member | Student ID |
|---|---|
| Arthakusie Ramadan Bangura | 905005138 |
| Mohamed L. Shaw | 905004655 |
| Sallieu Osman Joseph Kamara | 905004442 |


BSc Information Technology, Semester 5, Limkokwing University of Creative Technology, Sierra Leone.
Module: DCOMP207 Web Programming. Examiner: Oluwatosin B. Ayorinde.
