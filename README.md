# Asana Replica API

Laravel 12 backend API for the Asana Replica project. This repository contains no frontend application.

## Local setup

1. Start MySQL from XAMPP.
2. Keep `.env` configured for the local `asana_replica` database.
3. Start the API from this folder:

```powershell
C:\xampp82\php\php.exe artisan serve --host=127.0.0.1 --port=8000
```

Health endpoint: `http://127.0.0.1:8000/api/v1/health`

The endpoint returns a clear API/database status and does not reveal connection errors or credentials. No application migrations are run automatically; Module 1's reviewed schema will be added deliberately.# Asana_Replica_Backend
