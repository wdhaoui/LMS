---
layout: default
title: Docker
---

# Docker

## Using Docker (development only - beginner-friendly guide)

**Warning**: this is for development/testing purposes *only*, this must **NOT** be used in production environments as it represents huge security risks, maintainability issues and performance degradations.

As a developer, by using Docker you can quickly get the platform running in DEV mode and experiment with code changes.

### Requirements:

* Docker Engine or Docker Desktop (latest), with at least 6 GB of memory
* Docker Compose v2 (`docker compose version`)

**Windows Users**: you can follow the official guide to install WSL 2 and then Docker Desktop:

[Docker Desktop WSL 2 backend](https://docs.docker.com/desktop/features/wsl/)

Then clone the project into your WSL's user folder (for example, `cd ~` and then `git clone` this repo's URL), then navigate into the new project folder (`cd Claroline`).

**Linux Users**: if your user id is not 1000 (see `id -u`), build the image with your own id: `docker compose build --build-arg UID=$(id -u) --build-arg GID=$(id -g)`.

### First installation

In the project folder, run the following command (it takes several minutes):

```sh
make setup
```

Then you can open [http://localhost:8000/](http://localhost:8000/) and log in with `admin` / `admin`.

### Daily use

```sh
make start   # start the containers
make stop    # stop the containers (the data is kept)
make update  # after a "git pull"
make help    # list all the commands
```

### Demo data

```sh
make fixtures        # load the demo data (or add the workshop to an existing course), nothing is deleted
make fixtures-reset  # delete the PHP course and its results, then load it again
make reinstall       # delete the whole database, reinstall the platform and load the demo data
```

It creates a PHP course (7 lessons, a workshop with 3 exercises corrected by the AI and a final exam of 10 questions) and a student account: `etudiant` / `etudiant`. It also gives all the users access to the "workspaces" and "progression" tools of the desktop.

The content is in `src/main/dev/Resources/fixtures/cours-php`.

### AI correction

The answers to the open questions can be corrected by Claude, see [AI correction](ai-correction.md). Add your API key to the `.env` file, which is not versioned, then run `make start`:

```sh
ANTHROPIC_API_KEY=sk-ant-...
```

### Services

| Service    | Role                                        | Address                                        |
|------------|---------------------------------------------|------------------------------------------------|
| `php`      | Apache and PHP 8.2                          | [http://localhost:8000](http://localhost:8000) |
| `webpack`  | webpack-dev-server (UI)                     | [http://localhost:8080](http://localhost:8080) |
| `worker`   | Executes the asynchronous jobs (Messenger)  | internal                                       |
| `database` | MySQL 8.0 (`claroline` / `claroline`)       | `127.0.0.1:3307`                               |
| `redis`    | User sessions                               | internal                                       |
| `mailpit`  | Catches all the emails sent by the platform | [http://localhost:8025](http://localhost:8025) |

If you change the port 8000, also change `internet.platform_url` in `files/config/platform_options.json`, otherwise some styles and images will not be loaded.

The port 8080 is hardcoded in Claroline and can not be changed.

The scheduled tasks are not executed automatically: run `make tasks`.

### Development

When you modify ReactJS components, the page will automatically refresh.

When you modify PHP files, you'll need to manually refresh the page. The worker keeps the code in memory, restart it with `make worker`.

Symfony regenerates `config/reference.php` in DEV mode, do not commit this change if it is unrelated to your work.
