<p align="center"><a href="https://laravel.com" target="_blank"><img src="https://raw.githubusercontent.com/laravel/art/master/logo-lockup/5%20SVG/2%20CMYK/1%20Full%20Color/laravel-logolockup-cmyk-red.svg" width="400" alt="Laravel Logo"></a></p>

<p align="center">
<a href="https://github.com/laravel/framework/actions"><img src="https://github.com/laravel/framework/workflows/tests/badge.svg" alt="Build Status"></a>
<a href="https://packagist.org/packages/laravel/framework"><img src="https://img.shields.io/packagist/dt/laravel/framework" alt="Total Downloads"></a>
<a href="https://packagist.org/packages/laravel/framework"><img src="https://img.shields.io/packagist/v/laravel/framework" alt="Latest Stable Version"></a>
<a href="https://packagist.org/packages/laravel/framework"><img src="https://img.shields.io/packagist/l/laravel/framework" alt="License"></a>
</p>

## تشغيل الـ Backend محلياً

يحتاج المشروع إلى PHP 8.5 وComposer، مع تفعيل إضافات `curl` و`fileinfo` و`mbstring` و`openssl` و`pdo_sqlite` و`zip` في ملف `php.ini`. تحقّق من نسخة PHP المستخدمة في الطرفية عبر `php -v`.

من PowerShell داخل مجلد المشروع، ثبّت الحزم من ملف القفل وجهّز قاعدة SQLite للتطوير المحلي. شغّل `key:generate` عند إنشاء ملف البيئة لأول مرة. إذا كان لديك ملف بيئة سابق، راجع اتصال قاعدة البيانات قبل تشغيل الترحيلات.

```powershell
composer install
if (-not (Test-Path .env)) {
    Copy-Item .env.example .env
    php artisan key:generate
}
if (-not (Test-Path database/database.sqlite)) {
    New-Item -ItemType File database/database.sqlite
}
php artisan migrate
php artisan test
php artisan serve --host=127.0.0.1 --port=8000
```

تحقّق من تشغيل الخادم عبر `http://127.0.0.1:8000/up` ومن اتصال الـ API بقاعدة البيانات عبر `http://127.0.0.1:8000/api/v1/properties`. تستخدم الاختبارات قاعدة SQLite منفصلة في الذاكرة.

## SPA authentication

For local development, use SQLite or the target PostgreSQL engine. The location and invitation migrations use partial unique indexes that MySQL does not support. Apply migrations with `php artisan migrate`. Several migrations deliberately require forward recovery, so use a separate empty database file when you need a clean local schema.

See [Angular SPA authentication](docs/AUTHENTICATION.md) for environment setup, the live HTTP CSRF check, and deployment review. The authentication API contract is in [OpenAPI](docs/openapi-auth.json).

## About Laravel

Laravel is a web application framework with expressive, elegant syntax. We believe development must be an enjoyable and creative experience to be truly fulfilling. Laravel takes the pain out of development by easing common tasks used in many web projects, such as:

- [Simple, fast routing engine](https://laravel.com/docs/routing).
- [Powerful dependency injection container](https://laravel.com/docs/container).
- Multiple back-ends for [session](https://laravel.com/docs/session) and [cache](https://laravel.com/docs/cache) storage.
- Expressive, intuitive [database ORM](https://laravel.com/docs/eloquent).
- Database agnostic [schema migrations](https://laravel.com/docs/migrations).
- [Robust background job processing](https://laravel.com/docs/queues).
- [Real-time event broadcasting](https://laravel.com/docs/broadcasting).

Laravel is accessible, powerful, and provides tools required for large, robust applications.

## Learning Laravel

Laravel has the most extensive and thorough [documentation](https://laravel.com/docs) and video tutorial library of all modern web application frameworks, making it a breeze to get started with the framework.

In addition, [Laracasts](https://laracasts.com) contains thousands of video tutorials on a range of topics including Laravel, modern PHP, unit testing, and JavaScript. Boost your skills by digging into our comprehensive video library.

You can also watch bite-sized lessons with real-world projects on [Laravel Learn](https://laravel.com/learn), where you will be guided through building a Laravel application from scratch while learning PHP fundamentals.

## Agentic Development

Laravel's predictable structure and conventions make it ideal for AI coding agents like Claude Code, Cursor, and GitHub Copilot. Install [Laravel Boost](https://laravel.com/docs/ai) to supercharge your AI workflow:

```bash
composer require laravel/boost --dev

php artisan boost:install
```

Boost provides your agent 15+ tools and skills that help agents build Laravel applications while following best practices.

## Contributing

Thank you for considering contributing to the Laravel framework! The contribution guide can be found in the [Laravel documentation](https://laravel.com/docs/contributions).

## Code of Conduct

In order to ensure that the Laravel community is welcoming to all, please review and abide by the [Code of Conduct](https://laravel.com/docs/contributions#code-of-conduct).

## Security Vulnerabilities

If you discover a security vulnerability within Laravel, please send an e-mail to Taylor Otwell via [taylor@laravel.com](mailto:taylor@laravel.com). All security vulnerabilities will be promptly addressed.

## License

The Laravel framework is open-sourced software licensed under the [MIT license](https://opensource.org/licenses/MIT).

## Reference data

See the [reference data setup, legacy migration notes and ERD](docs/REFERENCE_DATA.md) and the [public API contract](docs/openapi-reference-data.json).

## Organizations

See the [organization setup, authorization model and ERD](docs/ORGANIZATIONS.md) and the [organization API contract](docs/openapi-organizations.json).
