# ShelfMaster User Accounts

## Overview
This document contains all user accounts configured in the ShelfMaster inventory management system.

## User Accounts

### 1. Super Admin
- **Name:** Super Admin
- **Email:** superadmin@shelfmasterapp.com
- **Role:** super_admin
- **Access Key:** SA_[SHA256_HASH]
- **API Key:** API_[SHA256_HASH]
- **Password:** password (default)
- **Permissions:** Full system access, user management, all modules

### 2. Operations Director
- **Name:** Operations Director
- **Email:** director@shelfmasterapp.com
- **Role:** director
- **Access Key:** OD_[SHA256_HASH]
- **API Key:** API_[SHA256_HASH]
- **Password:** password (default)
- **Permissions:** Administrative access, inventory oversight, reporting

### 3. Warehouse Manager
- **Name:** Warehouse Manager
- **Email:** manager@shelfmasterapp.com
- **Role:** admin
- **Access Key:** WM_[SHA256_HASH]
- **API Key:** API_[SHA256_HASH]
- **Password:** password (default)
- **Permissions:** Inventory management, stock movements, purchase orders

### 4. Inventory Supervisor
- **Name:** Inventory Supervisor
- **Email:** supervisor@shelfmasterapp.com
- **Role:** admin
- **Access Key:** IS_[SHA256_HASH]
- **API Key:** API_[SHA256_HASH]
- **Password:** password (default)
- **Permissions:** Inventory oversight, stock adjustments, reporting

### 5. Stock Clerk
- **Name:** Stock Clerk
- **Email:** clerk@shelfmasterapp.com
- **Role:** staff
- **Access Key:** SC_[SHA256_HASH]
- **API Key:** API_[SHA256_HASH]
- **Password:** password (default)
- **Permissions:** Basic inventory operations, stock viewing

## Role Hierarchy

### Super Admin (super_admin)
- Highest level access
- Can manage all users
- Full system configuration
- All module permissions

### Director (director)
- Administrative oversight
- Reporting and analytics
- User management (except super admins)
- All inventory modules

### Admin (admin)
- Inventory management
- Purchase order management
- Stock movements
- Category and supplier management
- Reporting access

### Staff (staff)
- Basic inventory operations
- Stock viewing
- Basic reporting
- Limited data entry

## Access Control System

### Access Keys
- Format: [ROLE_PREFIX]_[16_CHARACTER_HASH]
- Used for system identification
- Role-based prefixes:
  - SA_ = Super Admin
  - OD_ = Director
  - WM_ = Warehouse Manager
  - IS_ = Inventory Supervisor
  - SC_ = Stock Clerk

### API Keys
- Format: API_[24_CHARACTER_HASH]
- Used for programmatic access
- Required for API authentication
- Passed via X-API-Key header or Authorization Bearer token

### Session Management
- Tracks user login times
- IP address and user agent logging
- Session token expiration (24 hours)
- Automatic cleanup of expired sessions

## Security Features

### Password Security
- All passwords use bcrypt hashing
- Default password: `password`
- Immediate password change recommended on first login

### Access Control
- Role-based permissions
- Granular permission system available
- API key authentication
- Session-based authentication

### Audit Trail
- User login tracking
- Session management
- Permission grant/revoke logging
- Stock movement attribution

## Database Schema

### Users Table
```sql
users (
    id, name, email, password_hash, role, 
    access_key, api_key, last_login, created_at
)
```

### User Sessions Table
```sql
user_sessions (
    id, user_id, session_token, ip_address, 
    user_agent, expires_at, created_at
)
```

### User Permissions Table
```sql
user_permissions (
    id, user_id, permission, resource, 
    granted_at, granted_by
)
```

## Management Interface

### User Management
- Access: `/users.php`
- Requires: Admin level access
- Features: CRUD operations, role assignment, key generation

### API Endpoints
- Base: `/api/users.php`
- Methods: GET, POST, PUT, DELETE
- Authentication: API Key required
- Permissions: Role-based access control

## Default Credentials

**Important:** Change default passwords after initial setup

| Role | Email | Password |
|------|-------|----------|
| Super Admin | superadmin@shelfmasterapp.com | password |
| Director | director@shelfmasterapp.com | password |
| Warehouse Manager | manager@shelfmasterapp.com | password |
| Inventory Supervisor | supervisor@shelfmasterapp.com | password |
| Stock Clerk | clerk@shelfmasterapp.com | password |

## Access Key Generation

Access keys and API keys are generated using SHA-256 hashing with the following formula:
```
Access Key: [ROLE_PREFIX] + '_' + UPPER(SUBSTRING(SHA2(email + role + timestamp, 256), 1, 16))
API Key: 'API_' + UPPER(SUBSTRING(SHA2('api_' + role + email + timestamp, 256), 1, 24))
```

This ensures:
- Access keys are always 19 characters (3 prefix + 1 underscore + 16 hash)
- API keys are always 28 characters (4 prefix + 1 underscore + 24 hash)
- No access key will ever match a password hash
- Unique keys for each user based on email, role, and timestamp

## Usage Examples

### Web Login
1. Navigate to `/login.php`
2. Enter email and password
3. System authenticates and creates session

### API Access
```bash
curl -H "X-API-Key: API_[USER_API_KEY]" \
     http://localhost/shelfmasterapp.com/api/users.php
```

### Access Key Verification
```php
$user = verify_access_key($pdo, 'SA_[ACCESS_KEY]');
if ($user) {
    // Grant access based on user role
}
```

## Maintenance

### Regular Tasks
- Review user access logs
- Clean up expired sessions
- Update user roles as needed
- Rotate API keys periodically

### Security Recommendations
- Enforce strong password policies
- Enable two-factor authentication (if implemented)
- Regular security audits
- Monitor for unusual access patterns

## Troubleshooting Authentication

### "Invalid Credentials" Error
If you're seeing "Invalid credentials" or "User not found in database":

1. **Check Database Schema:**
   - Ensure the database has been updated with the latest schema
   - Run: `mysql -u root shelfmaster < database/schema.sql`

2. **Verify User Exists:**
   - Check if users are in the database: `SELECT email, role FROM users;`
   - Users should have emails ending in `@shelfmasterapp.com`

3. **Test Password Hash:**
   - Default password for all users: `password`
   - Password hash: `$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9lltC1u/1tDD7/8SG5GHe`

4. **Debug Login Process:**
   - The login.php now shows specific error messages:
     - "User not found in database" = User doesn't exist
     - "Password does not match" = Wrong password

### Quick Database Reset
If users don't exist, run this SQL:
```sql
INSERT INTO users (name, email, password_hash, role, access_key, api_key)
VALUES
    ('Super Admin', 'superadmin@shelfmasterapp.com', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9lltC1u/1tDD7/8SG5GHe', 'super_admin', 'SA_TEMP', 'API_TEMP'),
    ('Director', 'director@shelfmasterapp.com', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9lltC1u/1tDD7/8SG5GHe', 'director', 'OD_TEMP', 'API_TEMP');
```

---
*Last Updated: December 4, 2025*
*System Version: ShelfMaster v1.0*
