# Laravel API backend

The app uses Laravel's normal structure and creates feature folders only when code needs them. This is an API-only project; it has no frontend views or assets.

```text
app/
  Http/Controllers/
    Controller.php
    HealthController.php
  Models/User.php
  Providers/AppServiceProvider.php
  Services/Common/DatabaseHealthService.php
bootstrap/
config/
database/
public/index.php
routes/api.php
routes/console.php
storage/
```

`routes/api.php` exposes `/api/v1/health`. Its controller delegates the database check to the shared service in `app/Services/Common`. Database credentials are local `.env` configuration. Feature-specific Requests, Resources, Middleware, Policies, and Notifications folders will be added when their first classes are implemented.