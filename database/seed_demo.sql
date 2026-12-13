-- Comptes de demonstration SwimPro (mots de passe du README)
SET NAMES utf8mb4;
USE swimpro;
INSERT INTO clubs(name,city,contact) SELECT 'Club Demo','Ville','contact@swimpro.local' FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM clubs);
SET @c = (SELECT id FROM clubs ORDER BY id LIMIT 1);
INSERT IGNORE INTO users(name,email,password,role,club_id) VALUES ('Administrateur','admin@swimpro.local','$2y$10$h47BF8pOZXr9/6PR9IJDMO.4Bgjx1pA9g3OovZe4.sS6Av21alGvK','admin',NULL);
INSERT IGNORE INTO users(name,email,password,role,club_id) VALUES ('Organisateur','organisateur@swimpro.local','$2y$10$r9JG4LHDqYKqAdPa0/tmj.lh6m8MLXX.pUGQN70EyB6/AJJvo.Mjm','organisateur',NULL);
INSERT IGNORE INTO users(name,email,password,role,club_id) VALUES ('Responsable club','club@swimpro.local','$2y$10$1.uEzKcwH.Zwu2IjpywAUuPulQGZTK.HiLdPN.DfOtUImuZz03j3y','club',@c);
INSERT IGNORE INTO users(name,email,password,role,club_id) VALUES ('Officiel','officiel@swimpro.local','$2y$10$lxW.L.TAAp1Bji3BBKpwTeu9ovKKWykMTZCCGEqLVgLrRkHTDLg1q','officiel',NULL);
INSERT IGNORE INTO users(name,email,password,role,club_id) VALUES ('Nageur demo','nageur@swimpro.local','$2y$10$D1Hb2ouRU1m0EVncApWYyuKqXMoHjByZdXAgxzGdC7EbmvuQecXfK','nageur',@c);
INSERT IGNORE INTO users(name,email,password,role,club_id) VALUES ('Entraineur','entraineur@swimpro.local','$2y$10$LNg4bHaPrKutZmRVx0yuqOwYZ.D9O5P6MzwFKjwoHRhY58hJvAILa','entraineur',@c);
SELECT email,role FROM users;
