<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>{{ $purpose === 'password_reset' ? 'Password reset code' : 'Sign-in code' }}</title>
</head>
<body style="margin:0;padding:24px;background:#f7f7f2;font-family:Inter,Arial,sans-serif;color:#1b2a1e;">
    <table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="max-width:480px;margin:0 auto;background:#ffffff;border-radius:16px;overflow:hidden;border:1px solid #e5e7eb;">
        <tr>
            <td style="padding:24px 24px 12px;text-align:center;">
                <strong style="font-size:20px;color:#1a4a2e;">{{ $brandName }}</strong>
            </td>
        </tr>
        <tr>
            <td style="padding:8px 24px 24px;text-align:center;">
                <p style="margin:0 0 12px;font-size:15px;color:#334155;">
                    @if ($purpose === 'password_reset')
                        Use this code to reset your password:
                    @else
                        Use this one-time code to sign in:
                    @endif
                </p>
                <div style="margin:16px auto;padding:14px 24px;display:inline-block;border-radius:12px;background:#ecfdf5;border:1px solid #bbf7d0;font-size:28px;font-weight:700;letter-spacing:6px;color:#133a22;">
                    {{ $code }}
                </div>
                <p style="margin:16px 0 0;font-size:13px;color:#64748b;">
                    This code expires in {{ $expiryMinutes }} minutes and can only be used once.
                </p>
                <p style="margin:12px 0 0;font-size:12px;color:#94a3b8;">
                    If you did not request this code, you can safely ignore this email.
                </p>
            </td>
        </tr>
    </table>
</body>
</html>
