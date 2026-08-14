<?php

function sendPasswordResetEmail(string $email, string $resetLink): bool
{
    $subject = 'Recover your Household App password';

    $message = "
Hello,

You requested a password reset for your Household App account.

Click the link below to reset your password:

{$resetLink}

This link will expire soon.

If you did not request this, please ignore this email.
";

    $headers = "From: no-reply@householdapp.local\r\n";
    $headers .= "Content-Type: text/plain; charset=UTF-8\r\n";

    return mail($email, $subject, $message, $headers);
}
