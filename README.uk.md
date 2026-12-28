# Laravel Permissions

[English](README.md)

Пакет виявляє дозволи Laravel-застосунку, оголошені повторюваними PHP-атрибутами, та автоматично синхронізує їхній каталог. Він **лише реєструє визначення дозволів**: не надає доступ самостійно, не видаляє існуючі права й не замінює політики авторизації Laravel.

## Вимоги

- PHP 8.3+
- Laravel 13
- Унікальне обмеження `(name, guard_name)` у кожній налаштованій таблиці дозволів

## Встановлення

Після публікації пакету на Packagist:

```bash
composer require skrynya/laravel-permissions
php artisan vendor:publish --tag=permissions-config
```

Провайдер реєструється автоматично. Якщо таблиці дозволів уже є (наприклад, Skrynya або Spatie-сумісні), залиш наявні міграції. Якщо глобальної таблиці немає, можна опублікувати опційну міграцію:

```bash
php artisan vendor:publish --tag=permissions-migrations
php artisan migrate
```

Міграція створює лише глобальний каталог дозволів, а не таблиці користувачів, ролей, організацій або призначень. Для організаційного каталогу використовуй, наприклад, [Laravel Organizations](https://packagist.org/packages/skrynya/laravel-organizations). Не публікуй дублюючу міграцію для вже наявної таблиці. Налаштуй назву таблиці та стратегію ідентифікаторів до міграції; надалі не змінюй їх без міграції схеми.

## Оголошення дозволів

```php
use Skrynya\Laravel\Permissions\Attributes\Permission;
use Skrynya\Laravel\Permissions\Enums\PermissionScope;

#[Permission('system.settings', scope: PermissionScope::Global)]
final class ItemController
{
    #[Permission('items.view', scope: PermissionScope::Organization)]
    public function index()
    {
        // Перевірка доступу через політику або middleware застосунку.
    }

    #[Permission('items.update', scope: PermissionScope::Organization)]
    #[Permission('items.view', scope: PermissionScope::Organization)]
    public function update()
    {
        // Обидва визначення реєструються; авторизація окремо.
    }
}
```

Атрибут підтримує класи та публічні методи, зокрема успадковані. Можна вказати кілька атрибутів. За замовчуванням область `Global`, guard — `web`; для іншого guard використовуй `guard: 'api'`. Назви й guard повинні містити 1–255 ASCII-символів: починатися з літери або цифри, далі дозволені літери, цифри, крапки, підкреслення, двокрапки та дефіси. Дублікати визначаються за областю, guard і назвою. Сканер не створює екземпляри контролерів.

За замовчуванням пошук відбувається в `app/Http/Controllers`, якщо така директорія існує. У `config/permissions.php` можна явно перелічити класи або налаштувати відповідність PSR-4 namespace і директорії:

```php
'discovery' => [
    'classes' => [
        App\Services\InventoryService::class,
    ],
    'paths' => [
        'App\\Http\\Controllers' => app_path('Http/Controllers'),
        'App\\Policies' => app_path('Policies'),
    ],
],
```

Налаштовуй директорії з довіреним кодом, що автозавантажується Composer. Відсутні директорії пропускаються; наявні шляхи, які не є директоріями, відхиляються. Сканер не створює контролери та не підключає довільні файли за межами налаштованого автозавантаження. Невалідний атрибут або відсутній явно налаштований клас зупиняє синхронізацію до запису в БД.

### Джерела дозволів з інших пакетів

Застосунок або пакет може реалізувати контракт `PermissionSource`, щоб збирати визначення прав із довірених метаданих без дублювання PHP-атрибутів.

```php
use Skrynya\Laravel\Permissions\Attributes\Permission;
use Skrynya\Laravel\Permissions\Contracts\PermissionSource;
use Skrynya\Laravel\Permissions\Enums\PermissionScope;

final class InventoryPermissionSource implements PermissionSource
{
    public function permissions(): iterable
    {
        yield new Permission('inventory.recount', PermissionScope::Organization);
    }
}
```

Зареєструйте клас у списку `permissions.discovery.sources` або позначте його в сервіс-провайдері:

```php
$this->app->tag(InventoryPermissionSource::class, PermissionSource::class);
```

Контейнер створює джерела лише під час discovery. Їхні визначення об'єднуються з атрибутами та дедуплікуються за scope, guard і назвою. До запису в БД усі елементи мають бути валідними об'єктами `Permission`. Джерело лише повертає визначення прав і не повинно саме записувати дані або надавати доступ.

## Пошук назв дозволів і кешування каталогу

Використовуй фасад пакета із доменом та дією замість повторення повної назви дозволу:

```php
use Skrynya\Laravel\Permissions\Enums\PermissionScope;
use Skrynya\Laravel\Permissions\Facades\Permissions;

Permissions::name('items', 'view'); // items.view (guard web, будь-який знайдений scope)
Permissions::name('items', 'view', PermissionScope::Organization);
Permissions::name('items', 'update', PermissionScope::Organization, 'api');
```

Повертаються лише назви, знайдені в атрибутах або зареєстрованих джерелах. Невідома комбінація викликає `InvalidPermissionException`. Необов'язковий scope обмежує пошук; guard за замовчуванням — `web`. Це пошук визначення, а не перевірка доступу. Політики Laravel і перевірки наданих прав залишаються окремими. Аргументи PHP-атрибутів та константи класів вимагають константних виразів, тому для оголошення використовуй рядки або константи застосунку. Джерела дозволів не повинні викликати фасад під час побудови власних визначень.

Каталог завантажується один раз на запит або завдання. Щоб не сканувати вихідні файли у наступних запитах, увімкни постійний Laravel-кеш (наприклад, Redis або file):

```php
'catalog_cache' => [
    'enabled' => true,
    'store' => 'redis', // null — налаштоване сховище за замовчуванням
    'key' => 'skrynya:permissions:catalog:v1',
    'ttl' => 900, // секунд
],
```

Кешуються лише метадані визначень (name, scope, guard), а не ролі, права користувачів чи їх призначення. Синхронізація завжди виконує свіжий discovery і оновлює кеш після успішного запису. Помилки читання кешу не блокують discovery; помилка запису кешу не скасовує успішну синхронізацію. Використовуй окремий ключ або префікс для кожного застосунку зі спільним кешем.

Після розгортання змінених визначень перебудуй або очисть каталог:

```bash
php artisan permissions:cache
php artisan permissions:clear
```

Перша команда наповнює кеш довіреними визначеннями, друга очищає лише ключ каталогу. Обидві команди не надають доступ і не записують у таблиці дозволів.

## Сховища та організації

```php
'connection' => null, // З'єднання застосунку за замовчуванням
'stores' => [
    'global' => [
        'table' => 'permissions',
        'id_generator' => null, // Автоінкремент або ідентифікатор від БД
        'timestamps' => true,
    ],
    'organization' => [
        'table' => 'organization_permissions',
        'id_generator' => null,
        'timestamps' => true,
    ],
],
```

Обидві таблиці містять `id`, `name`, `guard_name` та опційно `created_at`/`updated_at`. Необхідний унікальний індекс `(name, guard_name)`. Для таблиці без часових міток встанови `timestamps` у false. Інші обов'язкові поля потребують значень за замовчуванням або власного сховища.

Організаційні дозволи є спільним **каталогом визначень**, а не призначеними правами. Кожна організація незалежно налаштовує свої ролі й дозволи користувачів через Laravel Organizations. Один користувач може мати різні права в різних організаціях. Глобальні та організаційні каталоги зберігаються окремо.

Запис виконується в транзакції через основне з'єднання БД. Додаються лише відсутні записи, а від конкурентних вставок захищає унікальний індекс. Ідентифікатори, метадані, дати, вручну створені дозволи, ролі та призначення не змінюються. Видалення атрибута не видаляє запис у БД. Нові дозволи не надаються автоматично наявним адміністраторам чи власникам організацій.

### Snowflake / Shortflake

Використовуй спільний контракт `Skrynya\Laravel\IdGenerator\Contracts\IdGenerator`. Для Skrynya з установленим [Laravel Shortflake](https://packagist.org/packages/skrynya/laravel-shortflake) вкажи в **обох** сховищах:

```php
'id_generator' => \Skrynya\Laravel\Shortflake\Identifiers\ShortflakeIdGenerator::class,
```

Опційна глобальна міграція створює bigint первинний ключ без автоінкременту, якщо налаштовано генератор. Пакет не дублює генератор і не створює таблицю стану.

### Власне сховище

Для іншої схеми, Eloquent або бібліотеки дозволів із кешем реалізуй `Skrynya\Laravel\Permissions\Contracts\PermissionStore`. Метод `addMissing(array $permissions, ?string $connection = null): int` має зберігати існуючі записи незмінними та повертати кількість доданих. У конфігурації вкажи клас реалізації в `store`. Стандартне сховище працює через Query Builder, не запускає Eloquent-події і не скидає кеші сторонніх бібліотек.

## Автоматична синхронізація

За замовчуванням пакет реєструє заплановану подію `permissions:sync`. Вона синхронно запускає `SyncPermissionsJob` кожні 15 хвилин під блокуванням Scheduler, яке охоплює всю роботу, а не лише відправку в чергу:

```php
'schedule' => [
    'enabled' => true,
    'cron' => '*/15 * * * *',
    'lock_minutes' => 30,
],
```

У production запускай звичайний Laravel Scheduler щохвилини, у development можна використати `php artisan schedule:work`. Для кількох scheduler-процесів потрібен спільний кеш із підтримкою блокувань. Термін блокування повинен перевищувати очікуваний час роботи. Унікальний індекс у БД залишається обов'язковим. Окрема Artisan-команда пакету не потрібна.

За потреби можна запустити джобу асинхронно:

```php
use Skrynya\Laravel\Permissions\Jobs\SyncPermissionsJob;

SyncPermissionsJob::dispatch();
```

## Інтеграція з онбордингом

Якщо онбординг створює ролі адміністратора та власника, синхронізуй каталог **до** призначення початкових дозволів. Виконай джобу негайно, через з'єднання транзакції онбордингу:

```php
use Illuminate\Support\Facades\Bus;
use Skrynya\Laravel\Permissions\Jobs\SyncPermissionsJob;

// Усередині транзакції онбордингу, після створення схеми:
Bus::dispatchNow(new SyncPermissionsJob($connection->getName()));

// Далі явно признач потрібні дозволи адміністратору та власнику.
```

Негайне виконання гарантує наявність визначень до створення призначень. За використання того самого з'єднання невдала транзакція онбордингу відкотить і синхронізацію. Виклик та призначення прав залишаються відповідальністю застосунку. Альтернатива для прямого синхронного виклику — `app(PermissionSynchronizer::class)->sync($connection->getName())`, де `PermissionSynchronizer` належить до `Skrynya\Laravel\Permissions\Services`.

## Тести

```bash
composer install
vendor/bin/pest --fail-on-warning --fail-on-risky --fail-on-deprecation
```

За замовчуванням тести використовують тимчасову SQLite БД. Для PostgreSQL налаштуй `PERMISSIONS_TEST_DB_CONNECTION=pgsql` та `PERMISSIONS_TEST_DB_HOST`, `PERMISSIONS_TEST_DB_PORT`, `PERMISSIONS_TEST_DB_DATABASE`, `PERMISSIONS_TEST_DB_USERNAME`, `PERMISSIONS_TEST_DB_PASSWORD` для окремої тестової БД. Тести створюють ізольовані таблиці з випадковими префіксами й видаляють їх після виконання кожного тесту. CI охоплює PHP 8.3–8.6 та PostgreSQL.

Ліцензія MIT.
