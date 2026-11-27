# Gym API – How everything works

This guide explains the project file by file, and explains the Laravel concepts behind it
(request lifecycle, middleware, pagination, validation, Eloquent, transactions, ...).

---

## 1. What the API does

A gym (edzőterem) has group **trainings** (yoga, spinning, ...). Members make **registrations** for a
training, for 1–4 persons. Registering lowers the training's `free_spots`; cancelling gives them back.
There is no login: every endpoint is public. Everything returns JSON.

| Method | URL | Purpose | Success |
|---|---|---|---|
| GET | `/api/trainings` | list (filter, sort, paginate) | 200 |
| POST | `/api/trainings` | create | 201 |
| GET | `/api/trainings/{training}` | one training + its registrations | 200 |
| PUT/PATCH | `/api/trainings/{training}` | update | 200 |
| DELETE | `/api/trainings/{training}` | delete (409 if it has registrations) | 204 |
| GET | `/api/trainings/{training}/registrations` | registrations of one training | 200 |
| GET | `/api/registrations` | all registrations, newest first | 200 |
| POST | `/api/registrations` | register (business logic!) | 201 |
| GET | `/api/registrations/{registration}` | one registration | 200 |
| PUT/PATCH | `/api/registrations/{registration}` | change name/email only | 200 |
| DELETE | `/api/registrations/{registration}` | cancel (gives spots back) | 204 |

---

## 2. The life of a request

Take `GET /api/trainings?max_price=2000&sort=-price`:

```
HTTP request
   │
   ▼
public/index.php                 the only file the web server runs; boots Laravel
   │
   ▼
bootstrap/app.php                configures routing, middleware, exception handling
   │
   ▼
MIDDLEWARE (the "api" group)     small filters that run before (and after) your code
   │
   ▼
routes/api.php                   matches URL + method  →  picks a controller method
   │
   ▼
FormRequest (IndexTrainingRequest)   validates the input; stops with 422 if invalid
   │
   ▼
Controller (TrainingController@index)   builds the query, calls the model
   │
   ▼
Model (Training)  ⇄  database    Eloquent turns objects into SQL and back
   │
   ▼
Resource (TrainingResource)      decides what the JSON looks like
   │
   ▼
JSON response (+ middleware on the way out)
```

If anything throws an exception (validation failure, missing record, ...), Laravel's
**exception handler** (configured in `bootstrap/app.php`) turns it into a JSON error.

---

## 3. File map – what each file is responsible for

| File / folder | Responsibility |
|---|---|
| `.env` | Settings that differ per machine: app name, database, locale. Never commit secrets. |
| `config/*.php` | Default settings; they read values from `.env` (e.g. `config/database.php`). |
| `bootstrap/app.php` | App wiring: which route files exist, global middleware, exception → JSON rules. |
| `routes/api.php` | URL → controller map. Everything here is automatically prefixed with `/api`. |
| `app/Http/Controllers/` | Receive a request, do the work, return a response. Keep them thin. |
| `app/Http/Requests/` | **FormRequest** classes: validation rules for one endpoint each. |
| `app/Http/Resources/` | **API Resources**: shape the JSON output of models. |
| `app/Models/` | **Eloquent models**: one class per table, with relations and casts. |
| `database/migrations/` | Version-controlled table definitions (the schema). |
| `database/factories/` | Recipes for generating fake rows. |
| `database/seeders/` | Scripts that fill the DB (using factories). |
| `database/database.sqlite` | The SQLite database file itself. |
| `tests/Feature/GymApiTest.php` | Automated tests that call the API like a client. |
| `storage/logs/laravel.log` | Error log – look here when you get a 500. |

### Files in this project, one by one

- **`routes/api.php`** – `Route::apiResource('trainings', TrainingController::class)` creates 5 routes
  (index, store, show, update, destroy) in one line. The extra
  `/trainings/{training}/registrations` route is declared by hand.
- **`TrainingController`** – `index` (filter/sort/paginate), `store`, `show`, `update`, `destroy`.
- **`RegistrationController`** – the same plus `forTraining`; `store` and `destroy` contain the
  free-spots business logic inside a database transaction.
- **`IndexTrainingRequest`** – validates `search, date, max_price, available, sort, per_page`.
- **`StoreTrainingRequest` / `UpdateTrainingRequest`** – validation for creating / updating a training.
- **`StoreRegistrationRequest` / `UpdateRegistrationRequest`** – same for registrations.
- **`TrainingResource` / `RegistrationResource`** – the JSON shape, including computed fields
  (`full`, `total_price`, `registered_at`).
- **`Training` / `Registration`** – models with `$fillable`, relations and the `starts_at` date cast.
- **`bootstrap/app.php`** – forces JSON for `/api/*` errors and defines the custom 404 message.

---

## 4. Middleware

**Middleware is code that wraps a request.** Think of it as a series of checkpoints (like airport
security) the request passes through *before* it reaches your controller, and the response passes
through again on the way *out*.

```php
public function handle(Request $request, Closure $next)
{
    // 1. code here runs BEFORE the controller
    $response = $next($request);     // pass the request to the next layer
    // 2. code here runs AFTER the controller, and can modify the response
    return $response;
}
```

A middleware can: let the request through, change it, or **stop it early** and return its own
response (e.g. "401 not logged in", "429 too many requests").

Common examples: authentication (`auth`), rate limiting (`throttle`), CORS headers, trimming
whitespace from input, starting sessions.

**Groups.** Laravel has two built-in groups: `web` (sessions, cookies, CSRF – for browser pages) and
`api` (stateless, for JSON APIs). Routes in `routes/api.php` use the `api` group. Among other
things it runs `SubstituteBindings`, the middleware that powers route model binding (section 8).

**Where you configure it in Laravel 11+:** `bootstrap/app.php`, in `->withMiddleware(...)`:

```php
->withMiddleware(function (Middleware $middleware) {
    $middleware->api(append: [MyMiddleware::class]);   // add to the api group
    $middleware->throttleApi();                        // enable rate limiting for the API
})
```

**Per route:** `Route::get(...)->middleware('throttle:60,1');`

**This project uses no custom middleware** – the gym API is public, so none is needed. If you
wanted, for example, to log every request, you would run `php artisan make:middleware LogRequests`,
write the `handle` method, and register it as above.

> Note: *exception handling* is separate from middleware. It lives in `->withExceptions(...)` in
> `bootstrap/app.php`.

---

## 5. Routing

`routes/api.php` maps `METHOD + URL` to a controller method.

- `{training}` in a URL is a **route parameter**.
- `Route::apiResource('trainings', TrainingController::class)` expands to:

| Method | URL | Controller method |
|---|---|---|
| GET | /api/trainings | index |
| POST | /api/trainings | store |
| GET | /api/trainings/{training} | show |
| PUT/PATCH | /api/trainings/{training} | update |
| DELETE | /api/trainings/{training} | destroy |

See all routes any time: `php artisan route:list --path=api`.

---

## 6. Controllers

A controller method receives the request (and route parameters), does the work, and returns a
response. Laravel uses **dependency injection**: just type-hint what you need
(`StoreTrainingRequest $request`, `Training $training`) and Laravel provides it.

Good controllers are thin: validation lives in FormRequests, JSON shape in Resources, queries in
models. The only "heavy" logic here is the registration transaction (section 11).

---

## 7. Validation – FormRequest classes

A FormRequest is a class with a `rules()` method. When you type-hint it in a controller method,
Laravel runs the rules **before** the method body. On failure it automatically returns **422** with:

```json
{ "message": "The name field is required.", "errors": { "name": ["The name field is required."] } }
```

Rule cheat sheet used here:

| Rule | Meaning |
|---|---|
| `required` | must be present |
| `nullable` | may be missing or null |
| `sometimes` | validate **only if the field was sent** (used for PATCH / partial updates) |
| `string`, `integer`, `email`, `date` | type checks |
| `max:100` | max length (strings) |
| `min:0` / `between:15,180` | numeric ranges |
| `after:now` | date must be in the future |
| `exists:trainings,id` | value must exist in that table/column |
| `in:a,b,c` | value must be one of the list |

`$request->validated()` returns **only the fields that passed validation and have rules**. This is
why `UpdateRegistrationRequest` only has `member_name` and `email`: even if a client sends
`persons` or `training_id`, they are not in `validated()` and never get saved.

Custom message example: `messages()` in `StoreTrainingRequest` sets the text for `starts_at.after`.

---

## 8. Eloquent models and relationships

A **model** represents a table. `Training` ↔ `trainings`, `Registration` ↔ `registrations`
(Laravel guesses the table name from the class name).

- `$fillable` – the columns allowed in mass assignment (`Training::create([...])`). Protects against
  clients setting columns you did not intend.
- `casts()` – converts raw DB values: `'starts_at' => 'datetime'` turns the string into a Carbon
  date object (so you can call `->isPast()`, `->format(...)`).
- **Relationships**:
  ```php
  // Training.php
  public function registrations(): HasMany { return $this->hasMany(Registration::class); }
  // Registration.php
  public function training(): BelongsTo { return $this->belongsTo(Training::class); }
  ```
  Foreign key `training_id` is found by naming convention.

Handy calls: `Training::create([...])`, `$t->update([...])`, `$t->delete()`, `Training::find(5)`,
`Training::findOrFail(5)`, `$t->registrations()->exists()`, `$t->increment('free_spots', 2)`.

### Route model binding
In `show(Training $training)`, Laravel sees the `{training}` URL part, **loads the matching row
itself**, and passes you the model. If no row exists it throws a not-found exception → our JSON 404.
(`SubstituteBindings` middleware does this.)

---

## 9. Migrations (the database structure)

Migrations are PHP files describing tables, so the schema is versioned like code.
File names start with a timestamp, so they run in order (`trainings` before `registrations`,
which needs it for the foreign key).

```php
$table->id();                                   // auto-increment primary key
$table->string('name', 100);                    // VARCHAR(100)
$table->dateTime('starts_at');
$table->unsignedInteger('free_spots')->default(0);   // non-negative, default 0
$table->foreignId('training_id')->constrained()->restrictOnDelete();
$table->timestamps();                           // created_at + updated_at
```

`restrictOnDelete()` makes the **database itself** refuse to delete a training that still has
registrations. (Our controller also checks first, to give a nice 409 instead of a DB error.)

Commands:

| Command | Effect |
|---|---|
| `php artisan migrate` | run new migrations |
| `php artisan migrate:fresh` | drop all tables and re-run everything |
| `php artisan migrate:fresh --seed` | the above + fill with test data (**the "one command" reset**) |
| `php artisan make:migration add_x_to_y_table` | new migration |

---

## 10. Factories and seeders

- A **factory** describes how to build one fake row. `TrainingFactory` picks a class name from a list,
  a Hungarian random name for the trainer (`APP_FAKER_LOCALE=hu_HU` in `.env`), a round start time,
  duration 45/60/90, a typical price, and 1–20 free spots. It has **states**: `->full()` (0 spots) and
  `->past()` (already happened).
- A **seeder** runs factories. `DatabaseSeeder` calls `TrainingSeeder` (15 normal + 3 full + 2 past
  = 20) and `RegistrationSeeder` (30 registrations). `RegistrationFactory` reuses existing
  trainings instead of creating new ones.

Use them: `php artisan migrate:fresh --seed`, or in tests: `Training::factory()->count(3)->create()`.

---

## 11. Business logic: registering and cancelling (transactions)

A **database transaction** groups several writes: either **all succeed or none are saved**.

```php
DB::transaction(function () {
    $training = Training::lockForUpdate()->findOrFail($id);   // lock the row
    // checks: already started? not enough spots? → throw ValidationException (422)
    $training->registrations()->create([...]);                // 1. save registration
    $training->decrement('free_spots', $persons);             // 2. lower free spots
});
```

- If a check fails or an exception is thrown anywhere inside, Laravel **rolls back** – nothing is saved.
- `lockForUpdate()` stops two simultaneous requests from taking the same last spot (on databases that
  support row locks; SQLite is single-writer anyway).
- Throwing `ValidationException::withMessages(['persons' => ['...']])` produces exactly the
  required response: HTTP 422 with `message` and `errors.persons`.
- Cancelling does the reverse in a transaction: `increment('free_spots', persons)` and delete.
- If `persons` is not sent, the code uses `1`.

---

## 12. API Resources (JSON output)

A Resource converts a model into the JSON array you want. Without it, you would leak every column.

- `new TrainingResource($training)` → one item, wrapped in `"data": {...}`.
- `TrainingResource::collection($paginator)` → a list wrapped in `"data": [...]`; if given a
  paginator it also adds `links` and `meta`.
- Computed fields: `'full' => $this->free_spots === 0`,
  `'total_price' => $this->persons * $this->training->price`.
- **Conditional fields** avoid extra queries and keep output clean:
  - `whenCounted('registrations')` – included only when `withCount('registrations')` was used.
  - `whenLoaded('training')` – included only if the relation was loaded (see N+1 below).

---

## 13. Pagination

Returning thousands of rows at once is slow, so lists are split into **pages**.

```php
$query->paginate(15);                 // 15 per page; reads ?page=2 from the URL automatically
->withQueryString();                  // keep ?search=...&sort=... in the next/prev links
```

The JSON gets two extra parts:

```json
{
  "data": [ ... ],
  "links": { "first": "...?page=1", "last": "...", "prev": null, "next": "...?page=2" },
  "meta":  { "current_page": 1, "per_page": 15, "total": 20, "last_page": 2, "from": 1, "to": 15 }
}
```

The client walks through pages with `?page=2`. This API lets the client choose the page size with
`?per_page=` (1–100, default 15), validated in `IndexTrainingRequest`.

SQL behind it: `LIMIT 15 OFFSET 15` for page 2, plus a `COUNT(*)` to calculate `total`.

---

## 14. Filtering and sorting (`GET /api/trainings`)

The query is built step by step, adding a condition only when the parameter was sent:

| Parameter | What it does |
|---|---|
| `search=jóga` | `name LIKE '%jóga%'` |
| `date=2026-11-20` | `whereDate('starts_at', ...)` – only that day |
| `max_price=2000` | `price <= 2000` |
| `available=1` | `free_spots > 0` |
| `sort=-price` | order by `price` descending (`-` prefix = descending), default `starts_at` |
| `per_page=10` | page size |

Sorting is whitelisted (`id, name, starts_at, price, free_spots`) in the FormRequest – never put raw
user input into `orderBy` without checking it, or clients could sort by columns you didn't intend.

Example: `/api/trainings?search=jóga&max_price=2000&sort=-price&per_page=10&page=2`

---

## 15. The N+1 query problem

Bad: list 15 trainings, and for each one run another query to count its registrations = 1 + 15
queries. Fix: **eager loading**, which fetches everything in a fixed number of queries.

- `withCount('registrations')` – counts in the same SQL query (`registrations_count`).
- `with('training')` – loads all related trainings in one extra query. Used for registration lists,
  because `training_name` and `total_price` need the training.

---

## 16. Errors and status codes

| Code | When | Where it comes from |
|---|---|---|
| 200 | successful read / update | `return new XResource(...)` |
| 201 | created | `->response()->setStatusCode(201)` |
| 204 | deleted, no body | `response()->noContent()` |
| 404 | unknown id or URL | route model binding → handler in `bootstrap/app.php` |
| 409 | deleting a training that has registrations | `abort(409, '...')` in `TrainingController@destroy` |
| 422 | validation failure / not enough spots / training started | FormRequest or `ValidationException` |

`shouldRenderJsonWhen(fn ($request) => $request->is('api/*') ...)` in `bootstrap/app.php` makes sure
errors under `/api` are always JSON, even if the client forgot the `Accept: application/json` header.

---

## 17. Testing

`tests/Feature/GymApiTest.php` calls the API in-process (no server needed) and asserts on status
codes, JSON and database contents. `RefreshDatabase` gives every test a clean in-memory SQLite
database, so **your real data is never touched**.

```powershell
php artisan test
```

Tests cover: listing/filter/sort/paging, parameter validation, create (201 + default 0 spots),
past-date validation, show with registrations, partial update, JSON 404, delete 204/409,
registering and cancelling (spots go down/up), default `persons = 1`, "not enough spots changes
nothing", started training, update ignoring `persons`/`training_id`, pagination of registration lists.

Manual testing: start the server with `php artisan serve`, then use Postman/Insomnia or:

```powershell
curl.exe "http://localhost:8000/api/trainings?per_page=2"
curl.exe -X POST http://localhost:8000/api/registrations -H "Content-Type: application/json" -H "Accept: application/json" -d "{\"training_id\":1,\"member_name\":\"Nagy Peter\",\"email\":\"peter@example.com\",\"persons\":2}"
```

Always send `Accept: application/json` from API clients.

---

## 18. Artisan cheat sheet

| Command | Purpose |
|---|---|
| `php artisan serve` | start the dev server at http://localhost:8000 |
| `php artisan migrate:fresh --seed` | rebuild the database with test data |
| `php artisan route:list --path=api` | list API routes |
| `php artisan make:model X -mfs` | model + migration + factory + seeder |
| `php artisan make:controller XController --api` | controller with the 5 API methods |
| `php artisan make:request StoreXRequest` | FormRequest |
| `php artisan make:resource XResource` | API Resource |
| `php artisan make:middleware Name` | middleware |
| `php artisan tinker` | interactive PHP shell with your app loaded |
| `php artisan config:clear` | clear cached config (after editing `.env`) |
| `php artisan test` | run tests |

---

## 19. Sample responses

Training (`GET /api/trainings/26`):

```json
{ "data": { "id": 26, "name": "Jóga", "trainer": "Kiss Anna", "starts_at": "2026-11-20 18:30:00",
  "duration": 60, "price": 2000, "free_spots": 1, "full": false, "registrations_count": 1,
  "registrations": [ { "id": 31, "training_id": 26, "member_name": "Nagy Péter",
    "email": "peter@example.com", "persons": 2, "registered_at": "2026-11-13 09:15" } ] } }
```

Registration (`POST /api/registrations`, 201):

```json
{ "data": { "id": 31, "training_id": 26, "training_name": "Jóga", "member_name": "Nagy Péter",
  "email": "peter@example.com", "persons": 2, "total_price": 4000, "registered_at": "2026-11-13 09:15" } }
```

Not enough spots (422):

```json
{ "message": "Not enough free spots (available: 1).",
  "errors": { "persons": ["Not enough free spots (available: 1)."] } }
```

---

## 20. Ideas for the bonus tasks

- **Revenue endpoint:** add a route + controller method that sums `persons` and multiplies by `price`
  (`$training->registrations()->sum('persons')`).
- **Filter by trainer:** one more `if ($request->filled('trainer'))` with a `LIKE` in `index()`
  and a rule in `IndexTrainingRequest`.
- **No double-booking of a trainer:** in `StoreTrainingRequest`, a closure or `Rule::unique` check on
  `trainer` + `starts_at`.
- **Uniform time format:** change `starts_at` to `format('Y-m-d H:i')` in `TrainingResource`.
