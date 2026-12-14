<?php
/*
 * SELHOMES — logout (POST + CSRF only, so a link or image cannot log staff out).
 * AI contribution declaration (supplied estimate; not independently verified): AI 45%, Human 55%.
 * AI-assisted sections, reasons and implications: Assisted with secure session termination and CSRF protection.
 * Human contribution (as reported): Established logout functionality and account security requirements.
 */

declare(strict_types=1);

require dirname(__DIR__) . '/app/bootstrap.php';
allow_methods('POST');
csrf_verify();
logout_staff();
session_start(); // fresh, empty session just to carry the message
flash('success', 'You have been logged out.');
redirect('login.php');
