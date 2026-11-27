ALTER TABLE tenants
    ADD COLUMN digital_id_photo_path varchar(255) NULL AFTER profile_photo_path;
