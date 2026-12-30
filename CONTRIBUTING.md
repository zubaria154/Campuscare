# CampusCare contribution guide

## Branches

- Keep main for releases. Do not commit directly to main.
- Use develop for reviewed changes.
- Start each task from the latest develop branch. Name the branch after the task, for example feature/database or feature/authentication.

## Before opening a pull request

1. Check that no other member is working on the same task.
2. Commit your actual work daily using Conventional Commits such as `feat(issues): validate report location`.
3. Test the change and record the result. State which checks could not run.
4. Open a pull request from the feature branch into develop. Include the branch name, purpose, test steps and any limitations.
5. Obtain at least one teammate review and wait for CI to pass before merging. Coordinate merges daily.

Keep passwords, API keys, .env files and private uploads out of Git. Use placeholders in .env.example.
