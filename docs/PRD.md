# Product Requirements Document (PRD)

## 1. Overview

**Project name:** Digital Museum Portal & QR‑Code System (Intranet version)  
**Stakeholders:**

- National Museum (Yangon) – Museum Curators & IT staff
- University of Computer Studies, Pyay (UCSY‑Pyay) – Student developers
- Ministry of Culture – Oversight & integration with the government portal

**Goal:** Provide a secure, locally‑hosted web application that allows museum staff to:

1. Register exhibits with rich metadata (name, description, image, historical period, origin,…).
2. Generate QR codes that link to a visitor‑facing page displaying the exhibit information.
3. Restrict access to the internal network (museum Wi‑Fi) so the data never becomes publicly reachable.

## 2. Scope

| In‑Scope                                                 | Out‑of‑Scope                                                           |
| -------------------------------------------------------- | ---------------------------------------------------------------------- |
| • Admin panel (login, CRUD for exhibits)                 |
| • QR‑code generation (PNG, printable)                    |
| • Visitor page (read‑only view of exhibit)               |
| • Private intranet deployment (Apache + PHP)             |
| • Basic authentication & role management (admin, viewer) |
| • Simple audit log (who added/edited)                    |
| • Documentation & PRD (this file)                        |
|                                                          | • Integration with the national “Digital Museum Portal” (future phase) |
|                                                          | • Mobile native app (outside web)                                      |
|                                                          | • Multi‑language support                                               |

## 3. Assumptions & Constraints

- **PHP is the preferred language** because most Myanmar government projects use it.
- The museum will host the application on an internal server (no public IP).
- Users will access the system via the museum’s Wi‑Fi; QR codes will contain the server’s **local IP** (e.g., `http://192.168.10.20/exhibit.php?id=123`).
- A MySQL (or MariaDB) instance is available on the same server.
- The system should run on Apache 2.4+ (or Nginx with PHP‑FPM) without special extensions.
- No external third‑party services (cloud storage, CDN) are allowed.

## 4. Functional Requirements

| ID       | Description                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                         |
| -------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| **FR‑1** | **User Authentication** – Admins must log in with username/password. Passwords stored using `password_hash()` (bcrypt).                                                                                                                                                                                                                                                                                                                                                                                                                                             |
| **FR‑2** | **Exhibit Management** – Admin can create, read, update, delete exhibits. Each exhibit stores a set of **core fields** (Name, Description, Image, Historical period, Origin) and an **attributes JSON blob** that can hold any number of additional key‑value pairs specific to that item (e.g., material, dimensions, curator notes, audio guide URL, 3D model link, etc.). The UI will render core fields in fixed form sections and allow staff to add “custom attributes” via a dynamic key‑value table that is saved as JSON in the `extra_attributes` column. |

| **FR‑3** | **QR Code Generation** – After saving an exhibit, the system generates a QR code (PNG, 300 dpi) that encodes the visitor URL `http://<local‑ip>/view.php?id=<exhibit_id>`. |
| **FR‑4** | **Visitor View** – Anyone on the internal network (no login) can open the visitor URL and see the exhibit details in a responsive page. |
| **FR‑5** | **Audit Log** – Record timestamp, admin username, and action (add/edit/delete) in a simple `audit_log` table. |
| **FR‑6** | **Access Restriction** – The web server is configured to listen only on the private LAN interface (e.g., `Listen 192.168.10.20:80`). |
| **FR‑7** | **Print‑Ready QR** – Provide a “Download QR” button that returns the PNG file for printing. |
| **FR‑8** | **Related Items** – On the visitor page, display a list of other exhibits that share at least one attribute (e.g., same historical period, material, or curator). The list appears at the bottom of the page as clickable thumbnails linking to their own visitor pages. |

## 5. Non‑Functional Requirements

| ID        | Requirement                                                                                                                                                                                                                                                                               |
| --------- | ----------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| **NFR‑1** | **Security** – Use HTTPS with a self‑signed certificate (or internal CA). All admin pages require authentication.                                                                                                                                                                         |
| **NFR‑2** | **Performance** – Page load < 2 seconds on a 100 Mbps LAN.                                                                                                                                                                                                                                |
| **NFR‑3** | **Scalability** – Must support up to 5 000 exhibits without major slowdown.                                                                                                                                                                                                               |
| **NFR‑4** | **Usability** – Admin UI built with Bootstrap 5, simple forms, mobile‑friendly.                                                                                                                                                                                                           |
| **NFR‑5** | **Maintainability** – Code organized in MVC‑like structure (separate `config.php`, `models/`, `views/`, `controllers/`).                                                                                                                                                                  |
| **NFR‑6** | **Backup** – Daily SQL dump script scheduled via `cron` on the server. This protects against data loss from hardware failure, accidental deletion, or corruption. A backup can be restored quickly, ensuring the museum’s exhibit information remains available without re‑entering data. |
| **NFR‑7** | **Deployment Flexibility** – The app can be packaged as a Docker image for easy replication on another intranet server, or exported as a portable ZIP containing source code, configuration, and a sample database dump.                                                                  |
| **NFR‑8** | **Printer Integration** – Provide a “Print QR” feature that sends the generated QR PNG directly to a locally‑connected printer via CUPS (Linux) or the Windows Print Spooler. Admin UI will include a drop‑down to select the printer and a “Print” button that triggers the job.         |

## 6. User Stories (example)

- **US‑1 (Admin)**: As an admin, I want to log in so I can manage exhibits securely.
- **US‑2 (Admin)**: As an admin, I want to upload an image for each exhibit so visitors can see a picture.
- **US‑3 (Admin)**: As an admin, after saving an exhibit I need a QR code I can print and stick next to the object.
- **US‑4 (Visitor)**: As a visitor connected to museum Wi‑Fi, I want to scan the QR code and instantly see the exhibit’s name, description and image.
- **US‑5 (Auditor)**: As an auditor, I want a log of who added/edited each exhibit for accountability.

## 7. Architecture Diagram

```mermaid
flowchart TD
    subgraph Server["Intranet Server (Apache + PHP)"]
        DB[(MySQL Database)]
        PHP[PHP Application]
        QR[QR Code Library (qrcode.php)]
    end
    Visitor[Visitor on Museum Wi‑Fi] -->|HTTP GET view.php?id=…| PHP
    Admin[Admin workstation] -->|HTTP POST admin.php| PHP
    PHP --> DB
    PHP --> QR
```

## 8. Technology Stack

| Layer          | Technology                                                 |
| -------------- | ---------------------------------------------------------- |
| **Web Server** | Apache 2.4 (or Nginx)                                      |
| **Language**   | PHP 8.2                                                    |
| **Database**   | MySQL / MariaDB                                            |
| **QR Library** | `phpqrcode` (or `endroid/qr-code` via Composer)            |
| **Frontend**   | HTML5, CSS3, Bootstrap 5, minimal JavaScript               |
| **Security**   | HTTPS (self‑signed), `password_hash()`, session‑based auth |
| **Deployment** | Local Linux (Ubuntu 22.04) or Windows Server with XAMPP    |

## 9. Deployment & Operations

1. **Setup Apache** to bind only to the private LAN IP.
2. **Create database** `digital_museum` with tables `exhibits`, `users`, `audit_log`.
3. **Place source** under `/var/www/digital_museum/` (or `c:\xampp\htdocs\digital_museum`).
4. **Run Composer** to install QR library.
5. **Create a cron job** for nightly DB dump (`mysqldump`).
6. **Provide a PDF with QR‑code printing guidelines** for museum staff.

## 10. Acceptance Criteria

- ✅ Admin can log in and manage exhibits.
- ✅ After saving an exhibit, a QR code image is generated and downloadable.
- ✅ Scanning the QR on a device connected to museum Wi‑Fi shows the correct exhibit page.
- ✅ All pages are reachable only via the internal IP (attempts from the public internet return a connection error).
- ✅ Audit log records every admin action.
- ✅ System passes a basic security review (no SQL injection, passwords hashed).

## 11. Risks & Mitigations

| Risk                                        | Impact               | Mitigation                                                                              |
| ------------------------------------------- | -------------------- | --------------------------------------------------------------------------------------- |
| **Server exposed to internet**              | Data leak            | Bind Apache to LAN IP, firewall rules to block external traffic                         |
| **Weak admin passwords**                    | Unauthorized changes | Enforce minimum password length, encourage strong passwords                             |
| **QR code points to wrong IP**              | Visitors see 404     | Use a configuration file (`config.php`) for base URL; validate on deploy                |
| **Image storage overflow**                  | Disk full            | Limit image size (2 MB max) and run periodic cleanup                                    |
| **Future integration with national portal** | Scope creep          | Design the visitor page to accept a `source=local` param; future API can be added later |

---

**Next steps**: Review this PRD with museum officials and university supervisors. Once approved, we can move to the **Technical Design** and then start implementation.

---

_Document created on 2026‑11‑11._
