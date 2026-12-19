<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Rules\StrongPassword;
use App\Support\Access;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;

class AuthController extends Controller
{
    /** Same shape as before: the user, their role and home location, and what they may do. */
    public static function userWithAccess(User $user): array
    {
        $user->loadMissing('location');
        $out = [
            'id' => $user->id,
            'username' => $user->username,
            'role' => $user->roleName(),
            'location_id' => $user->location_id,
            'full_name' => $user->full_name,
            'must_change_password' => $user->must_change_password,
        ];
        if ($user->location) {
            $out['location'] = ['id' => $user->location->id, 'name' => $user->location->name];
        }
        $out['access'] = Access::forClient($user);

        return $out;
    }

    public function login(Request $request)
    {
        // Only the app's own pages get a session (Sanctum stateful domains); other sites cannot sign in.
        abort_unless($request->hasSession(), 403, 'Sign in from the app');
        $data = $request->validate([
            'username' => ['required', 'string'],
            'password' => ['required', 'string'],
        ], ['required' => 'Username and password required', 'string' => 'Username and password required']);

        $user = User::where('username', $data['username'])->first();
        // Check a hash even when the user does not exist, so timing does not reveal valid usernames.
        $ok = $this->passwordMatches($data['password'], $user?->password);
        if ($user?->isLocked()) {
            abort(423, 'Account locked after too many failed logins. Try again later.');
        }
        if (! $user || ! $ok) {
            if ($user) {
                $this->recordFailedLogin($user);
            }
            abort(401, 'Invalid username or password');
        }
        abort_unless($user->active, 403, 'Account is disabled');

        $user->forceFill(['failed_logins' => 0, 'locked_until' => null, 'last_login_at' => now()]);
        if (! str_starts_with($user->password, '$2y$') || Hash::needsRehash($user->password)) {
            $user->password = $data['password']; // older hash: store a current bcrypt hash instead
        }
        $user->save();

        Auth::guard('web')->login($user);
        $request->session()->regenerate(); // new session id on login prevents session fixation

        return ['user' => self::userWithAccess($user)];
    }

    public function logout(Request $request)
    {
        if ($request->hasSession()) {
            Auth::guard('web')->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();
        }

        return ['ok' => true];
    }

    public function me(Request $request)
    {
        return self::userWithAccess($request->user());
    }

    public function changePassword(Request $request)
    {
        $user = $request->user();
        $current = $request->input('current_password');
        $next = $request->input('new_password');
        if (! is_string($current) || ! is_string($next) || $current === '' || $next === '') {
            abort(400, 'Current and new password required');
        }
        abort_unless($this->passwordMatches($current, $user->password), 400, 'Current password is incorrect');
        if ($error = StrongPassword::check($next, $user->username)) {
            abort(400, $error);
        }
        abort_if($next === $current, 400, 'New password must be different');

        $user->forceFill(['password' => $next, 'must_change_password' => false])->save();
        // Other devices are signed out; this one stays signed in.
        $user->endSessions($request->session()->getId());
        $request->session()->put('password_hash_web', $user->getAuthPassword());

        return ['user' => self::userWithAccess($user->fresh())];
    }

    /**
     * Sends a reset link to the account's e-mail, when e-mail is set up. The answer is the same
     * whether or not the account exists, so it cannot be used to find usernames.
     */
    public function forgotPassword(Request $request)
    {
        $id = mb_strtolower(trim((string) $request->input('identifier')));
        abort_if($id === '', 400, 'Username or e-mail required');
        $emailEnabled = ! in_array(config('mail.default'), ['log', 'array'], true);
        $user = User::where('active', true)->whereNotNull('email')
            ->where(fn ($q) => $q->whereRaw('LOWER(username) = ?', [$id])->orWhereRaw('LOWER(email) = ?', [$id]))
            ->first();
        if ($user && $emailEnabled) {
            $token = Password::broker()->createToken($user);
            $url = config('management.frontend_url').'/login?'.http_build_query(['reset' => $token, 'email' => $user->email]);
            ResetPassword::createUrlUsing(fn () => $url);
            $user->notify(new ResetPassword($token));
        }

        return ['ok' => true, 'emailEnabled' => $emailEnabled];
    }

    public function resetPassword(Request $request)
    {
        $token = $request->input('token');
        $email = $request->input('email');
        $password = $request->input('password');
        if (! is_string($token) || ! is_string($password) || ! is_string($email) || $token === '' || $password === '') {
            abort(400, 'Token and password required');
        }
        $user = User::where('email', mb_strtolower($email))->first();
        abort_unless($user && Password::broker()->tokenExists($user, $token), 400, 'Reset link is invalid or expired');
        if ($error = StrongPassword::check($password, $user->username)) {
            abort(400, $error);
        }
        $user->forceFill(['password' => $password, 'must_change_password' => false, 'failed_logins' => 0, 'locked_until' => null])->save();
        Password::broker()->deleteToken($user);
        $user->endSessions();

        return ['ok' => true];
    }

    /** bcrypt, or the unsalted SHA-256 hashes of very old accounts (replaced at their next login). */
    private function passwordMatches(string $password, ?string $hash): bool
    {
        if ($hash === null) {
            static $dummy;
            $dummy ??= Hash::make('dummy-password-for-timing');
            password_verify($password, $dummy);

            return false;
        }
        if (preg_match('/^[a-f0-9]{64}$/i', $hash)) {
            return hash_equals(strtolower($hash), hash('sha256', $password));
        }

        // Hashes from the Node.js version start with $2a$/$2b$; PHP checks them as $2y$.
        return password_verify($password, preg_replace('/^\$2[ab]\$/', '\$2y\$', $hash));
    }

    /** Counts a wrong password; after too many in a row the account is locked for a while. */
    private function recordFailedLogin(User $user): void
    {
        $max = config('management.lockout.max_failures');
        $failures = $user->failed_logins + 1;
        $user->forceFill($failures >= $max
            ? ['failed_logins' => 0, 'locked_until' => now()->addMinutes(config('management.lockout.minutes'))]
            : ['failed_logins' => $failures])->save();
    }
}
