# BAMStay Login (PHP)

This folder contains the PHP sign-in page for the BAMStay tenant and
administrator portal. It uses the parent BAMStay application's database,
authentication helpers, and shared login styles.

Open the page through the local Apache/PHP server:

**http://localhost/bamstay/BAMStay/bamstay-login/**

The page requires the parent application's configured database and its
`remember_tokens` migration for the optional 30-day **Keep me signed in**
feature. PHP is served by Apache; no Node.js, React, TypeScript, or build step
is used.
