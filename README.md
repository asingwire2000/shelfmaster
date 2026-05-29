# ShelfMaster Inventory Management System

**ShelfMaster** is a modern, secure, and robust inventory management and Point of Sale (POS) system built with PHP 8 and MySQL. It is designed to streamline retail and wholesale operations with a focus on ease of use, security, and data accuracy.

![ShelfMaster Dashboard](https://via.placeholder.com/800x400?text=ShelfMaster+Dashboard)

## 🚀 Key Features

### 🛒 Point of Sale (POS)
- **Dual Pricing Modes**: Seamlessly switch between **Retail** and **Wholesale** prices during sales.
- **Smart Calculations**: Automatic profit margin calculation and bulk price adjustments.
- **Real-time Stock Checks**: Prevents selling out-of-stock items.
- **Receipt Generation**: Professional invoices/receipts for every transaction.

### 📦 Inventory Management
- **Centralized Stock**: Track quantity, reorder levels, and bin locations.
- **Automated Pricing**: Auto-calculate retail (markup) and wholesale (discount) prices from cost.
- **Low Stock Alerts**: Real-time notifications for items needing replenishment.
- **Purchase Orders**: Manage supplier interactions and incoming stock workflow.

### 👥 Role-Based Access Control (RBAC)
Secure, permission-based access for different team members:
- **Super Admin**: Complete system control and configuration.
- **Director**: Executive oversight and strategic reporting.
- **Admin**: Operational management (staff, inventory, settings).
- **Manager**: Day-to-day operations (sales, orders, reports).
- **Staff**: Front-line sales and basic customer management.

### 🛡️ Enterprise-Grade Security
- **Hardened Security**: Protected against SQL Injection, XSS, and CSRF attacks.
- **Secure Headers**: Implemented CSP, HSTS, and other security headers.
- **Input Sanitization**: rigorous validation of all user inputs.
- **Secure Sessions**: HTTPOnly and secure cookie management.

### 💾 Data Safety
- **Auto-Backups**: Automated daily database backups with 7-day retention.
- **Audit Logs**: Comprehensive tracking of critical system actions.

### 🎨 Modern UI/UX
- **Dark Mode**: Built-in theme toggle for comfortable viewing.
- **Responsive Design**: Works perfectly on desktop, tablet, and mobile.
- **Interactive Dashboards**: Live charts and KPI cards for business health at a glance.

---

## 💻 System Requirements
- **PHP**: 8.1 or higher
- **Database**: MySQL 8.0+ or MariaDB 10+
- **Web Server**: Apache, Nginx, or IIS
- **Extensions**: PDO, OpenSSL, MBString

## 🛠️ Installation & Setup

1. **Clone/Download**:
   Extract files to your web root (e.g., `c:/laragon/www/shelfmasterapp.com`).

2. **Database Setup**:
   - Create a new MySQL database.
   - Import `database/schema.sql` to set up tables.
   - (Optional) Import `database/seed_data.sql` for demo data.

3. **Configuration**:
   Copy `config/config.sample.php` to `config/config.php` and update:
   ```php
   return [
       'db_host' => 'localhost',
       'db_name' => 'your_database',
       'db_user' => 'your_user',
       'db_pass' => 'your_password',
       // ...
   ];
   ```

4. **Ready to Go!**
   Navigate to the URL in your browser. Default credentials:
   - **User**: `admin@shelfmaster.com`
   - **Password**: `password` (Change immediately after login!)

## 📚 Usage Guide

### Creating a Sale
1. Navigate to **Sales (POS)**.
2. Select **Retail** or **Wholesale** mode using the toggle.
3. Scan or search for products to add to cart.
4. Process payment and generate receipt.

### Managing Users & Roles
1. Go to **Users**.
2. Click **View Roles** to see hierarchy.
3. Click **Add User** to create new staff accounts.
4. Assign predefined roles (Manager, Staff, etc.) from the dropdown.

### System Backups
Backups run automatically. To view or restore:
- Check the `/backups` directory in the project root.
- Use the **Settings** page (if enabled) or standard MySQL tools to restore.

## 🤝 Contribution
Contributions are welcome! Please fork the repository and submit a pull request.

## 📄 License
Privately Licensed. All Rights Reserved.
