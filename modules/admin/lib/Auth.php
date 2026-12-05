<?php
/**
 * Who may open the control panel, and how that is remembered.
 * Кто может открыть панель управления и как это запоминается.
 *
 * There is no database, so the session lives in PHP's own storage and the password lives
 * in the module settings file. That is enough for a parish site: one person, one login,
 * no user table to leak.
 * Базы нет, поэтому сессия живёт в штатном хранилище PHP, а пароль — в файле настроек
 * модуля. Для приходского сайта этого достаточно: один человек, один вход, нет таблицы
 * пользователей, которую можно утечь.
 */
declare(strict_types=1);

final class Auth
{
    /** How many failures are forgiven before the panel stops answering for a while. */
    /** Сколько неудач прощается, прежде чем панель замолчит на время. */
    private const MAX_ATTEMPTS = 5;

    /** Pause in seconds after the limit is reached. */
    /** Пауза в секундах после исчерпания попыток. */
    private const LOCK_SECONDS = 900;

    /**
     * Start the session once, with a cookie that scripts cannot read.
     * Один раз запускает сессию с куки, недоступной скриптам.
     *
     * SameSite=Lax is deliberate: the panel is opened by a person clicking a link, so a
     * cross-site POST has no reason to carry the session, and that alone stops most CSRF.
     * SameSite=Lax выбран намеренно: панель открывает человек по ссылке, поэтому
     * межсайтовому POST незачем нести сессию, и это само по себе снимает большую часть CSRF.
     */
    public static function start(): void
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            return;
        }
        $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
            || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
        session_set_cookie_params([
            'lifetime' => 0,
            'path' => '/',
            'httponly' => true,
            'secure' => $https,
            'samesite' => 'Lax',
        ]);
        @session_name('parish_admin');
        @session_start();
    }

    /**
     * Is somebody signed in?
     * Кто-то вошёл?
     */
    public static function check(): bool
    {
        self::start();
        return ($_SESSION['admin_user'] ?? null) === self::login() && self::login() !== '';
    }

    /**
     * Configured login name.
     * Настроенное имя пользователя.
     */
    public static function login(): string
    {
        $settings = Settings::read('admin');
        $login = trim((string)($settings['login'] ?? ''));
        return $login;
    }

    /**
     * Is the panel configured at all? Without a login and a password it stays shut.
     * Панель вообще настроена? Без логина и пароля она остаётся закрытой.
     *
     * This is the safe default: a freshly cloned site has no settings file, and an open
     * panel would be the first thing a scanner finds.
     * Это безопасное умолчание: у только что склонированного сайта файла настроек нет,
     * и открытая панель была бы первой находкой сканера.
     */
    public static function configured(): bool
    {
        $settings = Settings::read('admin');
        $login = trim((string)($settings['login'] ?? ''));
        return $login !== '' && self::passwordFits($settings, '') !== null;
    }

    /**
     * Check a login and a password.
     * Проверяет логин и пароль.
     *
     * @return array{ok: bool, detail: string}
     */
    public static function attempt(string $login, string $password): array
    {
        self::start();
        $locked = self::lockedUntil();
        if ($locked > 0) {
            return ['ok' => false, 'detail' => 'слишком много попыток, подождите ' . (int)ceil($locked / 60) . ' мин.'];
        }

        $settings = Settings::read('admin');
        $expected = trim((string)($settings['login'] ?? ''));
        $fits = self::passwordFits($settings, $password);
        // Сравнение без раннего выхода: время ответа не должно выдавать, что угадан логин.
        // A comparison without an early exit: the response time must not reveal a guessed login.
        $loginOk = hash_equals($expected, trim($login));
        if (!$loginOk || $fits !== true) {
            $_SESSION['admin_fail'] = (int)($_SESSION['admin_fail'] ?? 0) + 1;
            if ($_SESSION['admin_fail'] >= self::MAX_ATTEMPTS) {
                $_SESSION['admin_lock'] = time() + self::LOCK_SECONDS;
                $_SESSION['admin_fail'] = 0;
            }
            // Причина одна и та же для неверного логина и пароля: иначе форма
            // подсказывала бы, какая половина угадана.
            // One reason for both a wrong login and a wrong password: otherwise the form
            // would tell which half was guessed.
            return ['ok' => false, 'detail' => 'неверный логин или пароль'];
        }

        // Новый идентификатор после входа: старая сессия не должна стать рабочей.
        // A new id after signing in: an old session must not become a working one.
        session_regenerate_id(true);
        $_SESSION['admin_user'] = $expected;
        $_SESSION['admin_fail'] = 0;
        unset($_SESSION['admin_lock']);
        return ['ok' => true, 'detail' => 'вход выполнен'];
    }

    public static function logout(): void
    {
        self::start();
        unset($_SESSION['admin_user']);
        session_regenerate_id(true);
    }

    /**
     * Seconds left in the lockout, zero when there is none.
     * Сколько секунд осталось до конца блокировки, ноль — если блокировки нет.
     */
    public static function lockedUntil(): int
    {
        $until = (int)($_SESSION['admin_lock'] ?? 0);
        return max(0, $until - time());
    }

    /**
     * Is the password in the settings one that matches the given attempt?
     * Подходит ли пароль из настроек к введённой попытке?
     *
     * Two forms are accepted: password_hash (preferred) and a plain password for the very
     * first launch, when the owner has not opened the panel yet. The plain form is never
     * written by the panel — it only reads what a person put there by hand.
     * Принимаются две формы: password_hash (предпочтительно) и открытый пароль для самого
     * первого запуска, пока владелец не открыл панель. Открытую форму панель никогда не
     * пишет — она только читает то, что человек вписал руками.
     *
     * @param array<string, mixed> $settings
     * @return bool|null null when no password is configured at all
     */
    private static function passwordFits(array $settings, string $password): ?bool
    {
        $hash = trim((string)($settings['password_hash'] ?? ''));
        if ($hash !== '') {
            return password_verify($password, $hash);
        }
        $plain = (string)($settings['password'] ?? '');
        if ($plain !== '') {
            return hash_equals($plain, $password);
        }
        return null;
    }

    /**
     * The token that makes a form submission belong to this session.
     * Токен, по которому отправка формы принадлежит этой сессии.
     */
    public static function csrf(): string
    {
        self::start();
        if (!is_string($_SESSION['admin_csrf'] ?? null) || $_SESSION['admin_csrf'] === '') {
            $_SESSION['admin_csrf'] = bin2hex(random_bytes(16));
        }
        return $_SESSION['admin_csrf'];
    }

    /**
     * Check a submitted token without leaking whether the session exists.
     * Проверяет присланный токен, не выдавая, существует ли сессия.
     */
    public static function csrfOk(mixed $token): bool
    {
        self::start();
        $expected = $_SESSION['admin_csrf'] ?? '';
        return is_string($token) && is_string($expected) && $expected !== '' && hash_equals($expected, $token);
    }
}
