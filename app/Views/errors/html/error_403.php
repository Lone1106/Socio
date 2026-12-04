<?php
/* 403 – CodeIgniter's CSRF check failed (Config\Security) – plain and bilingual on purpose: error pages must not depend on the database or the settings. */
\App\Filters\SecurityHeaders::sendForErrorPage();
?><!DOCTYPE html>
<meta charset="utf-8">
<meta name="robots" content="noindex, nofollow">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Invalid form token</title>
<p style="font-family:sans-serif;margin:3rem auto;max-width:40rem;padding:0 1rem;text-align:center;line-height:1.5">
    Invalid or expired form token. Please go back, reload the page and try again. / Ungültiges oder abgelaufenes Formular-Token. Bitte gehen Sie zurück, laden Sie die Seite neu und versuchen Sie es erneut.
</p>
