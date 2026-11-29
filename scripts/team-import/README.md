# EWA — sample Team members

15 sample members for the Drupal content type **Team**, in English and Arabic.

| File | What it is |
|---|---|
| `team.json` | the 15 members: name, position, excerpt, content (EN + AR), Team Type, photo |
| `images/` | `team-01.jpg` … `team-15.jpg` — AI-generated portraits of people who do not exist (made with Figma's image AI), 884×790 like the current team photos |
| `import-team.php` | Drush script that creates (or updates) the members |

## Import

```
cd <drupal root>            # the folder with vendor/
vendor/bin/drush php:script /path/to/team-import/import-team.php
vendor/bin/drush cr
```
Windows (XAMPP): `vendor\bin\drush.bat php:script D:\path\to\team-import\import-team.php`

Running it again updates the same members (matched by English title) instead of copying them.

Remove them:
```
IMPORT_MODE=delete vendor/bin/drush php:script /path/to/team-import/import-team.php
```

## Fields filled

| Field | Value |
|---|---|
| Title | the member's name (EN + AR) |
| Position (`field_position`) | e.g. Finance Manager / المدير المالي |
| Excerpt (`field_excerpt`) | one line (EN + AR) |
| Content (`field_content`, Full HTML) | two paragraphs (EN + AR) |
| Image (`field_image`, Media: Image) | `images/team-NN.jpg`, saved in `public://team/` |
| Team Type (`field_team_type`, vocabulary **teams**) | random: 4 Board Member, 10 Management, 1 CEO — never Employee |

The names and the people in the photos are fictional — replace them with the real staff before going live.
To change a photo, replace `images/team-NN.jpg` and run the script again.
