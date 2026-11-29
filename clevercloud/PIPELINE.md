# Parquet pipeline schedule

The Laravel scheduler starts this pipeline every day at 14:00 UTC. The event is
registered only inside the existing task-server guard and production check in
`app/Console/Kernel.php`. The overlap lock prevents a second run from starting
while the current run is active.
The latest run's output is written to `storage/logs/parquet-pipeline.log`.

`clevercloud/cron.json` already starts `php artisan schedule:run` every minute,
so it does not need a separate cron entry for the pipeline.

## Production task-server setup

On the production task-server application in Clever Cloud, configure:

- `APP_ENV=production`
- `APP_IS_TASK_SERVER=true`
- `CC_POST_BUILD_HOOK=./clevercloud/post_build_pipeline.sh`

The post-build hook creates `pipeline/.venv` and installs the versions pinned in
`pipeline/requirements.txt`. Configure this hook on the production task-server
app so the production web applications and non-production apps do not install
these Python packages.

The pipeline expects the mounted `bucket-data` filesystem at the project root.
It removes its date-specific working directory when a normal run finishes.

