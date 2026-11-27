-- Copy existing sign-in accounts into the inventory database once.
-- Afterward, manage accounts and their active status in the inventory database.
-- If an account number already exists, update it with the old account details.
INSERT INTO inventory_system.users
    (user_id, username, first_name, last_name, password, status)
SELECT user_id, username, first_name, last_name, password, status
FROM user_info.user
ON DUPLICATE KEY UPDATE
    username = VALUES(username),
    first_name = VALUES(first_name),
    last_name = VALUES(last_name),
    password = VALUES(password),
    status = VALUES(status);
