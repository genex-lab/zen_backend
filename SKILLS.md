# Каталог скиллов

## Обязательные скиллы

Начинай каждую задачу с [karpathy-guidelines](.agents/skills/karpathy-guidelines/SKILL.md). Выполняй только прямо запрошенные действия.

## Обязательные требования OWASP

При работе над документацией, написании и ревью кода, подготовке и проведении тестов следуй [требованиям OWASP в ZenPrix](docs/security/owasp.md). Применяй их вместе с профильными скиллами.

- Для документации определи применимые требования OWASP ASVS и критерии приёмки.
- Для кода сверяй решения с соответствующими рекомендациями OWASP Cheat Sheet Series.
- Для тестирования используй OWASP Web Security Testing Guide. Указывай, какие проверки выполнены и что осталось непроверенным.

## Скиллы по типам задач

Единственный источник навыков — [`.agents/skills/`](.agents/skills/) в корне репозитория. Перед работой прочитай соответствующий `SKILL.md` и применимые файлы правил, на которые он ссылается.

| Тип задачи | Обязательный навык |
| --- | --- |
| Перед установкой, созданием, переносом, обновлением или регистрацией любого проектного навыка обязательно используй | [zenprix-skill-installer](.agents/skills/zenprix-skill-installer/SKILL.md) |
| Разработка, изменение, отладка, ревью и рефакторинг Laravel | [laravel-best-practices](.agents/skills/laravel-best-practices/SKILL.md) |
| Создание и изменение тестов | [testing-best-practices](.agents/skills/testing-best-practices/SKILL.md) |
| Определение соглашений проекта | [infer-conventions](.agents/skills/infer-conventions/SKILL.md) |
| Разработка интерфейса с Tailwind CSS | [tailwindcss-development](.agents/skills/tailwindcss-development/SKILL.md) |
| Развёртывание в Laravel Cloud | [deploying-to-cloud](.agents/skills/deploying-to-cloud/SKILL.md) |

## Обновление навыков

Обновляй навыки в корневом каталоге. При обновлении инструкций Laravel Boost используй `--ignore-skills`. Не создавай копии или символические ссылки в каталогах приложений.
