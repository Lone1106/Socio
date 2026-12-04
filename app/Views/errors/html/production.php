<?php
/* Shown in production for unexpected errors (details are in writable/logs/) – plain and bilingual on purpose: error pages must not depend on the database or the settings. */
\App\Filters\SecurityHeaders::sendForErrorPage();
?><!DOCTYPE html>
<meta charset="utf-8">
<meta name="robots" content="noindex, nofollow">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Error</title>
<p style="font-family:sans-serif;margin:3rem auto;max-width:40rem;padding:0 1rem;text-align:center;line-height:1.5">
    An unexpected error occurred. Please try again later. / Ein unerwarteter Fehler ist aufgetreten. Bitte versuchen Sie es später erneut.
</p>
