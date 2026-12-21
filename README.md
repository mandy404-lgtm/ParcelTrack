# ParcelTrack – Parcel Management and Tracking System

## 1. Project Overview

ParcelTrack is a web-based Parcel Management and Tracking System developed using PHP and MySQL. The system helps manage parcel registration, assignment, delivery tracking, and delivery confirmation.

It provides different functionalities for three user roles: **Admin, Seller, and Rider**. Each role has specific permissions to ensure that users can only access the features relevant to their responsibilities.

## 2. Main Features

### User Authentication and Management
- Seller account registration.
- Secure login and logout.
- Role-based access control for Admin, Seller, and Rider.
- Admin can create and manage Rider accounts.
- Password change and password reset functionality.
- Account lockout after repeated failed login attempts.

### Parcel Management
- Sellers can register parcels.
- Unique tracking numbers are generated for parcels.
- Sellers can view and manage their own parcels.
- Parcel search and status filtering.
- Public parcel tracking using a tracking number.
- Parcel status history.

### Parcel Assignment and Delivery
- Admin can assign and reassign parcels to Riders.
- Riders can view parcels assigned to them.
- Riders can update parcel delivery statuses.
- Delivery proof can be uploaded.
- Delivery information and status updates are recorded.

### Admin Dashboard
- Dashboard for monitoring parcel activities.
- User and Rider management.
- Parcel assignment management.
- Overview of parcel delivery statistics.

## 3. Technologies Used

| Technology | Purpose |
|---|---|
| PHP | Backend development |
| MySQL | Database management |
| HTML | Web page structure |
| CSS | Web page styling |
| JavaScript | Client-side functionality |
| Bootstrap (if used) | Responsive user interface |
| XAMPP | Local development environment |
| phpMyAdmin | Database management |
| Git and GitHub | Version control and collaboration |

## 4. System Requirements

- Windows operating system
- XAMPP (Apache and MySQL)
- PHP version compatible with the project
- MySQL or MariaDB
- Web browser (Google Chrome, Microsoft Edge, or Firefox)
- Visual Studio Code (recommended)

## 5. Installation and Setup Instructions

### Step 1: Clone the Repository

Open a terminal and navigate to the XAMPP `htdocs` directory.

```bash
cd C:\xampp\htdocs
```

Clone the group repository:

```bash
git clone <GROUP_GITHUB_REPOSITORY_URL>
```

Open the project folder in Visual Studio Code.

```bash
cd ParcelTrack
```

### Step 2: Start XAMPP

1. Open the XAMPP Control Panel.
2. Start Apache.
3. Start MySQL.
4. Ensure both services are running.

### Step 3: Create the Database

1. Open your browser.
2. Visit `http://localhost/phpmyadmin/`.
3. Create a database named:

```text
parceltrack_db
```

4. Select the newly created database.
5. Open the **Import** tab.
6. Import the project's database SQL file.
7. Confirm that the required tables have been created.

**Note:** Use the SQL database file included in the repository. If it has a different filename, select that file during import.

### Step 4: Configure the Database Connection

Open the database configuration files in the project:

```text
config/database.php
config/database.local.php
```

Configure the database connection using your local MySQL settings.

Example local configuration:

```php
<?php

return [
    'host' => '127.0.0.1',
    'dbname' => 'parceltrack_db',
    'username' => 'root',
    'password' => '',
];
```

Adjust the settings according to your local MySQL configuration.

**Important:** Do not commit real database passwords, secret keys, or other sensitive configuration values to the public Git repository. Follow the project's configuration structure and keep local secrets private.

### Step 5: Access the Application

Open your browser and visit:

```text
http://localhost/ParcelTrack/
```

Navigate to the login or registration page to access the system.

### Step 6: Initial Admin Account Setup

If the project includes the `setup_admin.php` script, use it through the command line from the project directory.

```bash
php setup_admin.php
```

Follow the instructions to create the initial Admin account.

The setup script is intended for command-line execution, not direct browser access.

## 6. User Roles

| User Role | Responsibilities |
|---|---|
| Admin | Manage users, create Riders, assign parcels, and monitor delivery activities. |
| Seller | Register parcels, view their own parcels, and track parcel information. |
| Rider | View assigned parcels, update delivery statuses, and submit delivery proof. |

## 7. Security Features

ParcelTrack incorporates several security measures:

- Password hashing using PHP password hashing functions.
- PDO prepared statements to help prevent SQL injection.
- Server-side input validation.
- HTML output encoding to help prevent Cross-Site Scripting (XSS).
- CSRF token validation for protected actions.
- Session ID regeneration after successful login.
- Role-based access control.
- Account lockout after repeated unsuccessful login attempts.
- Secure password reset tokens with expiration.
- Audit logging for important system activities.
- Access restrictions for protected pages and user roles.
- Validation of uploaded delivery proof files.

## 8. Project Directory Structure

```text
ParcelTrack/
│
├── admin/
│   ├── dashboard.php
│   ├── create_rider.php
│   ├── manage_users.php
│   └── assign_parcels.php
│
├── seller/
│   └── dashboard.php
│
├── rider/
│   └── dashboard.php
│
├── config/
│   ├── database.php
│   └── database.local.php
│
├── includes/
│   ├── auth.php
│   ├── functions.php
│   └── delivery.php
│
├── uploads/
│
├── login.php
├── logout.php
├── register.php
├── change_password.php
├── forgot_password.php
├── reset_password.php
├── setup_admin.php
└── README.md
```

*Note: This is an overview of the main project files. The actual repository may contain additional files and folders.*

## 9. Testing

The system is tested using functional and security test cases, including:

- User registration and validation.
- Login authentication and account lockout.
- Role-based access restrictions.
- Password change and reset.
- SQL injection input testing.
- Cross-Site Scripting (XSS) input testing.
- Session management and logout.
- Parcel registration and tracking.
- Parcel assignment and reassignment.
- Rider delivery status updates.
- Delivery proof upload validation.

Refer to the project's testing documentation for detailed test cases, expected results, actual results, and testing evidence.

## 10. Repository

**Group GitHub Repository:**

<GROUP_GITHUB_REPOSITORY_URL>

The repository contains the ParcelTrack source code, database setup files, and installation instructions.

## 11. Development Team

Developed as a group software development project.

**Project Name:** ParcelTrack – Parcel Management and Tracking System

**Development Environment:** PHP, MySQL, and XAMPP
