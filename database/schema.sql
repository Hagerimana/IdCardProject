CREATE DATABASE IF NOT EXISTS id_project CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE id_project;

CREATE TABLE IF NOT EXISTS admins (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    username VARCHAR(100) NOT NULL UNIQUE,
    password_hash VARCHAR(255) NOT NULL,
    full_name VARCHAR(150) NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE IF NOT EXISTS citizens (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    id_number VARCHAR(20) UNIQUE NULL,
    first_name VARCHAR(120) NOT NULL,
    surname VARCHAR(120) NOT NULL,
    birth_date DATE NOT NULL,
    gender ENUM('male', 'female') NOT NULL,
    occupation VARCHAR(150) NOT NULL,
    email VARCHAR(190) NULL,
    photo_path VARCHAR(255) NOT NULL,
    province_name VARCHAR(120) NOT NULL,
    province_code CHAR(3) NOT NULL,
    commune_name VARCHAR(120) NOT NULL,
    commune_code CHAR(3) NOT NULL,
    district_name VARCHAR(150) NOT NULL,
    father_card_number VARCHAR(20) NULL,
    father_name VARCHAR(190) NOT NULL,
    father_name_source ENUM('lookup', 'manual') NOT NULL DEFAULT 'manual',
    mother_card_number VARCHAR(20) NULL,
    mother_name VARCHAR(190) NOT NULL,
    mother_name_source ENUM('lookup', 'manual') NOT NULL DEFAULT 'manual',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);
