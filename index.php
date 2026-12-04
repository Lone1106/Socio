<?php
/*
 * Socio runs from the public/ folder. This file is only reached when the web server ignores .htaccess files
 * and the app folder itself is the web root – then the app's data in writable/ could be downloaded, so it refuses to
 * run. Point the web root (document root) of the domain to public/ instead.
 */
http_response_code(503);
header('Content-Type: text/html; charset=UTF-8');
?><!DOCTYPE html>
<meta charset="utf-8">
<title>Socio</title>
<p style="font-family:sans-serif;margin:3rem auto;max-width:40rem;line-height:1.5">
    Please set the web root (document root) of this site to the <code>public/</code> folder of Socio, or enable
    <code>.htaccess</code> files (Apache with mod_rewrite).<br><br>
    Bitte stellen Sie das Web-Verzeichnis (Document Root) dieser Seite auf den Ordner <code>public/</code> von Socio
    ein oder aktivieren Sie <code>.htaccess</code>-Dateien (Apache mit mod_rewrite).
</p>
