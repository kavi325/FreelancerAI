# FreelancerAI

### AI-Powered Freelancing Platform

FreelancerAI is a web-based freelancing platform designed to connect clients with skilled freelancers through a centralized digital marketplace.

The platform allows clients to publish projects, receive proposals, assign work, and manage payments. Freelancers can create professional profiles, showcase their skills, browse available projects, submit proposals, and deliver completed work.

Developed as a university software development project, FreelancerAI demonstrates the implementation of a database-driven web application with role-based access, project management, and simulated payment processing.

---

## Key Features

### User Management
- User registration and authentication.
- Role-based access for Clients, Freelancers, Management, and Super Administrators.
- Profile management.
- Account and user administration.

### Freelancer Features
- Create and manage professional profiles.
- Add and manage professional skills.
- Set hourly rates and availability.
- Browse available projects.
- Submit project proposals.
- Track proposal and assignment statuses.
- Submit completed work through file uploads or GitHub links.
- View payment and earnings history.
- View client reviews and ratings.

### Client Features
- Create and manage projects.
- Define project budgets and deadlines.
- Specify required skills.
- Review freelancer proposals.
- Assign projects to freelancers.
- Monitor assignment progress.
- Review submitted work.
- Make simulated payments.
- View payment history.
- Review freelancers.

### Administration
- Platform dashboard and statistics.
- User management.
- Freelancer and client management.
- Management account administration.
- Super Administrator management.
- AI service management.
- Payment and review management.
- Platform information and settings.

### Management Portal
- View freelancer directory.
- View client directory.
- Access management profile information.

### Payment Management
- Record assignment payments.
- Support payment method selection.
- Generate transaction references.
- Track payment statuses.
- View transaction history.

**Note:** Payment processing is simulated for demonstration purposes. No actual financial transactions are processed through an external payment gateway.

---

## Technology Stack

| Technology | Purpose |
|---|---|
| PHP | Backend development |
| MySQL / MariaDB | Database management |
| HTML5 | Web page structure |
| CSS3 | Styling and responsive layouts |
| JavaScript | Frontend interactions |
| PDO | Database connectivity |
| Laragon | Local development environment |

---

## Database

The application uses a relational database named:

`ai_freelance_platform`

The database is organized around the following main entities:

- USER
- CLIENT
- FREELANCER
- MANAGEMENT
- ADMINISTRATION
- AI_SERVICE
- AI_SKILL
- PROJECT
- USER_PROJECT
- PROJECT_REQUIREMENT
- PROPOSAL
- ASSIGNMENT
- PAYMENT
- REVIEW

The database uses relational associations to connect users, projects, proposals, assignments, payments, and reviews.

---

## Installation and Setup

Follow these steps to run FreelancerAI locally.

### 1. Requirements

Install the following:

- [Laragon](https://laragon.org/)
- PHP
- MySQL or MariaDB
- A web browser

### 2. Clone the Repository

Open your terminal and execute:

```bash
git clone https://github.com/YOUR-USERNAME/FreelancerAI.git
```

### 3. Move the Project

Place the cloned project inside your Laragon web directory:

```text
C:\laragon\www\FreelancerAI
```

### 4. Start Laragon

Start the following services:

- Apache
- MySQL

### 5. Create the Database

Open phpMyAdmin:

```text
http://localhost/phpmyadmin
```

Create a database named:

```sql
ai_freelance_platform
```

Import the project's SQL database file into the newly created database.

### 6. Configure Database Connection

Open:

```text
config/database.php
```

Configure the database connection according to your local environment.

Example:

```php
<?php

$host = "localhost";
$dbname = "ai_freelance_platform";
$username = "root";
$password = "";

try {
    $pdo = new PDO(
        "mysql:host=$host;dbname=$dbname;charset=utf8mb4",
        $username,
        $password
    );

    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);

} catch (PDOException $e) {
    die("Database connection failed.");
}
```

### 7. Run the Application

Open your browser and navigate to:

```text
http://localhost/FreelancerAI/
```

The application should now be accessible locally.

---

## Project Structure

```text
FreelancerAI/
│
├── admin/
├── auth/
├── client/
├── freelancer/
├── management/
├── projects/
├── proposals/
├── assignments/
├── payments/
├── reviews/
├── includes/
├── config/
├── assets/
│   ├── css/
│   └── js/
├── uploads/
│   └── deliveries/
└── index.php
```

The project is organized into separate modules according to user roles and application functionality.

---

## Platform Workflow

The main application workflow follows these stages:

1. **Registration:** Users register and access the platform according to their assigned roles.
2. **Project Creation:** Clients publish projects with descriptions, budgets, deadlines, and required skills.
3. **Proposal Submission:** Freelancers browse available projects and submit proposals.
4. **Project Assignment:** Clients review proposals and select suitable freelancers.
5. **Work Delivery:** Freelancers complete their assigned work and submit deliverables.
6. **Payment:** Clients make simulated payments for completed assignments.
7. **Reviews:** Clients and freelancers can review each other after assignment completion.

---

## User Roles

| Role | Responsibilities |
|---|---|
| Client | Publish projects, manage proposals, review work, and make payments |
| Freelancer | Manage profiles, submit proposals, and deliver assignments |
| Management | Access designated user and staff management functions |
| Super Administrator | Manage and oversee the overall platform |

---

## Project Objectives

- Develop a centralized freelancing marketplace.
- Provide an organized project and proposal management process.
- Connect clients with freelancers based on skills and requirements.
- Implement role-based access and administration.
- Manage assignment delivery and payment records.
- Demonstrate relational database design and backend development.
- Build a user-friendly and responsive web application.

---

## Development Notes

- This project is intended for educational and demonstration purposes.
- Payment processing is simulated.
- Local development requires a configured PHP and MySQL/MariaDB environment.
- Database credentials should be configured locally and should not be committed to a public repository.
- Uploaded delivery files should be handled securely in a production deployment.

---

## Development Team

**FreelancerAI** is developed as a university software development project.

**Developed by:**   Member 1 : K.G.K.N.Kaleekotuwa – 27106086
                    Member 2 : W.S De Silva - 27106084
                    Member 3 : Joannah Stephen - 27109121
                    Member 4 : Chathuni Vimendika - 27109116
                    Member 5 : Shashiru Kavindi Jayawardena - 27109013
                    Member 6 : J.P.S.V. Thilakarathne - 27109017


**Institution:** NSBM Green University, University of Plymouth UK

---

## License

This project is developed for educational purposes. All rights reserved by the respective project contributors.

---

<p align="center">
  <strong>FreelancerAI</strong><br>
  Your Skills. Your Intelligence. Your Opportunities.
</p>
