<?php
require __DIR__.'/app/bootstrap.php';
try { redirect(current_user()?'app.php':'login.php'); }
catch(Throwable $e){ http_response_code(503);echo '<h1>GJS TMS</h1><p>Nyalakan MySQL di XAMPP, impor database/gjs_tms.sql melalui phpMyAdmin, lalu periksa config/database.php.</p>'; }
