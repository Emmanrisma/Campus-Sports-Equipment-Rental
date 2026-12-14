<?php
// Run this once (php generate_hash.php or open in browser) to get a real
// password hash. Copy the output into database.sql (or run an UPDATE),
// then delete this file — don't leave it on the live server.

$plainPassword = 'campus123';
echo password_hash($plainPassword, PASSWORD_DEFAULT), PHP_EOL;