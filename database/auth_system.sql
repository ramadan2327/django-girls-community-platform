-- Django Girls Community Platform: database setup
-- How to use: open phpMyAdmin, click the SQL tab, paste this whole file and click Go.

CREATE DATABASE IF NOT EXISTS auth_system
  CHARACTER SET utf8mb4
  COLLATE utf8mb4_general_ci;

USE auth_system;

-- Members
CREATE TABLE IF NOT EXISTS users (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  full_name VARCHAR(100) NOT NULL,
  email VARCHAR(150) NOT NULL UNIQUE,
  password_hash VARCHAR(255) NOT NULL,
  role ENUM('member','admin') NOT NULL DEFAULT 'member',
  member_type ENUM('learner','mentor') NOT NULL DEFAULT 'learner',
  interests VARCHAR(255) NULL,
  bio TEXT NULL,
  avatar VARCHAR(255) NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
);

-- Events, workshops and training sessions
CREATE TABLE IF NOT EXISTS events (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  title VARCHAR(150) NOT NULL,
  description TEXT NOT NULL,
  event_type ENUM('event','workshop','training') NOT NULL DEFAULT 'event',
  topic VARCHAR(60) NOT NULL,
  location VARCHAR(150) NOT NULL,
  event_date DATETIME NOT NULL,
  capacity INT UNSIGNED NULL,
  created_by INT UNSIGNED NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL
);

-- Which member registered for which event
CREATE TABLE IF NOT EXISTS event_registrations (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  event_id INT UNSIGNED NOT NULL,
  user_id INT UNSIGNED NOT NULL,
  status ENUM('registered','attended','cancelled') NOT NULL DEFAULT 'registered',
  registered_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY one_registration (event_id, user_id),
  FOREIGN KEY (event_id) REFERENCES events(id) ON DELETE CASCADE,
  FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
);

-- Learning materials library
CREATE TABLE IF NOT EXISTS resources (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  title VARCHAR(150) NOT NULL,
  description VARCHAR(500) NOT NULL,
  resource_type ENUM('tutorial','article','video','document') NOT NULL DEFAULT 'tutorial',
  topic VARCHAR(60) NOT NULL,
  url VARCHAR(255) NOT NULL,
  created_by INT UNSIGNED NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL
);

-- Training progress: which member started or finished which resource
CREATE TABLE IF NOT EXISTS resource_progress (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  user_id INT UNSIGNED NOT NULL,
  resource_id INT UNSIGNED NOT NULL,
  status ENUM('in_progress','completed') NOT NULL DEFAULT 'in_progress',
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY one_progress (user_id, resource_id),
  FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
  FOREIGN KEY (resource_id) REFERENCES resources(id) ON DELETE CASCADE
);

-- Discussion forum: topics and replies
CREATE TABLE IF NOT EXISTS forum_topics (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  user_id INT UNSIGNED NOT NULL,
  title VARCHAR(150) NOT NULL,
  body TEXT NOT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
);

CREATE TABLE IF NOT EXISTS forum_posts (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  topic_id INT UNSIGNED NOT NULL,
  user_id INT UNSIGNED NOT NULL,
  body TEXT NOT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (topic_id) REFERENCES forum_topics(id) ON DELETE CASCADE,
  FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
);

-- Mentorship requests between a learner and a mentor
CREATE TABLE IF NOT EXISTS mentorships (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  mentee_id INT UNSIGNED NOT NULL,
  mentor_id INT UNSIGNED NOT NULL,
  message VARCHAR(300) NOT NULL,
  status ENUM('pending','accepted','declined') NOT NULL DEFAULT 'pending',
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY one_request (mentee_id, mentor_id),
  FOREIGN KEY (mentee_id) REFERENCES users(id) ON DELETE CASCADE,
  FOREIGN KEY (mentor_id) REFERENCES users(id) ON DELETE CASCADE
);

-- Sample events (dates are set relative to the day you import this file, so they are always upcoming)
INSERT INTO events (title, description, event_type, topic, location, event_date, capacity) VALUES
('Introduction to Python Workshop', 'Learn the basics of Python in a friendly hands-on session. No experience needed.', 'workshop', 'Python', 'Community Hall, Freetown', TIMESTAMP(DATE_ADD(CURDATE(), INTERVAL 14 DAY), '10:00:00'), 30),
('Build Your First Website', 'Create a simple web page with HTML and CSS and put it online.', 'workshop', 'Web Development', 'Computer Lab, Freetown', TIMESTAMP(DATE_ADD(CURDATE(), INTERVAL 21 DAY), '14:00:00'), 25),
('Careers in Tech Panel', 'Hear from women working in technology and ask them your questions.', 'event', 'Career', 'Community Hall, Freetown', TIMESTAMP(DATE_ADD(CURDATE(), INTERVAL 35 DAY), '15:00:00'), 50),
('Databases and SQL Training', 'A beginner training session on designing tables and writing SQL queries.', 'training', 'Databases', 'Computer Lab, Freetown', TIMESTAMP(DATE_ADD(CURDATE(), INTERVAL 42 DAY), '10:00:00'), 20),
('UI Design Basics', 'Colors, typography and layout: how to make an app look professional.', 'workshop', 'Design', 'Community Hall, Freetown', TIMESTAMP(DATE_ADD(CURDATE(), INTERVAL 49 DAY), '11:00:00'), 25);

-- Sample learning resources
INSERT INTO resources (title, description, resource_type, topic, url) VALUES
('Django Girls Tutorial', 'The step-by-step tutorial that takes you from zero to your first web application.', 'tutorial', 'Django', 'https://tutorial.djangogirls.org/en/'),
('Django Official Documentation', 'The complete reference for the Django web framework.', 'document', 'Django', 'https://docs.djangoproject.com/en/stable/'),
('MDN Learn Web Development', 'Free lessons on HTML, CSS and JavaScript from Mozilla.', 'tutorial', 'Web Development', 'https://developer.mozilla.org/en-US/docs/Learn'),
('The Python Tutorial', 'The official introduction to the Python language.', 'tutorial', 'Python', 'https://docs.python.org/3/tutorial/'),
('PHP Manual', 'The official reference for every PHP function.', 'document', 'Web Development', 'https://www.php.net/manual/en/'),
('SQL Tutorial', 'Short lessons on writing SQL queries, with examples you can try.', 'tutorial', 'Databases', 'https://www.w3schools.com/sql/'),
('Material Design Guidelines', 'Google''s guide to layout, color and typography in interfaces.', 'article', 'Design', 'https://m3.material.io/'),
('Developer Roadmaps', 'Visual guides to the skills needed for different tech careers.', 'article', 'Career', 'https://roadmap.sh/');