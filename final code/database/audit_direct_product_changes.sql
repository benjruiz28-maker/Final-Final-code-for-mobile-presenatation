-- Run this once to record product changes made directly in the database.
-- Direct database changes are not linked to a signed-in user.
ALTER TABLE stock_logs
    MODIFY user_id INT NULL,
    MODIFY platform ENUM('WEB', 'MOBILE', 'DATABASE') NOT NULL DEFAULT 'DATABASE';

DROP TRIGGER IF EXISTS audit_products_after_insert;
DROP TRIGGER IF EXISTS audit_products_after_update;
DROP TRIGGER IF EXISTS audit_products_after_delete;

DELIMITER $$

-- Record the starting quantity when a product is added directly.
CREATE TRIGGER audit_products_after_insert
AFTER INSERT ON products
FOR EACH ROW
BEGIN
    IF COALESCE(@inventory_app_audit_managed, 0) <> 1 THEN
        INSERT INTO stock_logs (product_id, user_id, action_type, quantity_changed, platform)
        VALUES (NEW.id, NULL, 'CREATED', NEW.quantity, 'DATABASE');
    END IF;
END$$

-- Record product detail changes separately from stock changes.
CREATE TRIGGER audit_products_after_update
AFTER UPDATE ON products
FOR EACH ROW
BEGIN
    IF COALESCE(@inventory_app_audit_managed, 0) <> 1 THEN
        IF NOT (
            OLD.name <=> NEW.name
            AND OLD.sku <=> NEW.sku
            AND OLD.category_id <=> NEW.category_id
            AND OLD.description <=> NEW.description
            AND OLD.unit_price <=> NEW.unit_price
            AND OLD.min_stock_threshold <=> NEW.min_stock_threshold
            AND OLD.image_path <=> NEW.image_path
        ) THEN
            INSERT INTO stock_logs (product_id, user_id, action_type, quantity_changed, platform)
            VALUES (NEW.id, NULL, 'UPDATED', 0, 'DATABASE');
        END IF;

        IF NEW.quantity <> OLD.quantity THEN
            INSERT INTO stock_logs (product_id, user_id, action_type, quantity_changed, platform)
            VALUES (
                NEW.id,
                NULL,
                IF(NEW.quantity > OLD.quantity, 'STOCK_IN', 'STOCK_OUT'),
                NEW.quantity - OLD.quantity,
                'DATABASE'
            );
        END IF;
    END IF;
END$$

-- Keep a history entry when a product is deleted.
CREATE TRIGGER audit_products_after_delete
AFTER DELETE ON products
FOR EACH ROW
BEGIN
    IF COALESCE(@inventory_app_audit_managed, 0) <> 1 THEN
        INSERT INTO stock_logs (product_id, user_id, action_type, quantity_changed, platform)
        VALUES (OLD.id, NULL, 'DELETED', -OLD.quantity, 'DATABASE');
    END IF;
END$$

DELIMITER ;
