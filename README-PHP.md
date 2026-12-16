# SmartBoard on XAMPP (PHP)
1. Copy this folder to `C:\xampp\htdocs\SmartBoard`, then start Apache and MySQL.
2. In phpMyAdmin, import `database/schema.sql` (skip if you already have the `smartboard` database).
3. Edit `public/api/config.php`: database login, staff code, owner code, Google client ID (optional).
4. Open http://localhost/SmartBoard/public/ and register an owner account.

## Design patterns (public/api/core.php)
- Creational: Singleton (`Database`), Factory (`LoginFactory`)
- Structural: Adapter (`GoogleAdapter`)
- Behavioral: Strategy (`LoginStrategy`), Chain of Responsibility (`Guard`)

## CRUD (public/api/index.php)
Rooms, extra charges and expenses: GET, POST, PUT, DELETE.

## Sessions and cookies
`$_SESSION` holds the signed-in user (cookie `SBSESSID`). `sb_last_user` is set at login and read by `GET api/session` to prefill the username.
