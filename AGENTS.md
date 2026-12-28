# AGENTS.md

## Size Limits
These apply to every source file and folder, new and existing. Generated files and database migrations are exempt. The numbers are warning signs: never split only to hit a number.

- One file has one responsibility. If you cannot describe it in one short sentence, split it.
- Lines per file: aim for under 300, not counting tests. Over 400, review it.
- Functions per service file: 1 public main function plus private helpers, ideally no more than 7 in total. Over 10, review it.
- Repositories and utility files may have more functions if they all serve the same object.
- Source files per folder: up to 7, tests not counted. From the 8th file, look for a group to move out.

## Folder Structure
- Organize by business domain, not by file type.
- A folder is large when it directly holds more than 7 source files, or files from 2 or more unrelated feature groups.
- Split a large part into smaller folders. If a subfolder is still large, split it again, level by level.
- Split only when each new folder can have a clear name.
- Keep each domain's data access and UI code in their own subfolders of that domain.
- If the framework requires a certain layout, follow the framework and group by domain inside it.

Example (shortened, only some services shown):

```
src/
  sales/
    order/
      create_order_service
      cancel_order_service
    payment/
      pay_order_service
      refund_service
  shared/
```

## Services (Lowest Level)
- Each service does exactly one thing and has its own file.
- Name it verb + object, following the language's naming convention.
- Services hold business logic only. No UI code and no raw SQL.
- Services access the database through a data access layer.

## Dependencies
- Outside code may only use a folder's public interface.
- No circular imports.
- Move code to `shared/` only when 2 or more places use it.

## Code Quality
- Use clear names. Avoid unclear abbreviations.
- Each function has one clear purpose.
- Reuse existing code before writing new code.
- Comments explain why, not what.
- Remove code that your change makes unused. Don't leave commented-out code.

## Errors and Logging
- Never silently ignore an error.
- Error messages say what failed and why.
- Log important actions and failures. Never log secrets or personal data.

## Security
- Validate all external input.
- Check permissions before sensitive actions.
- Use parameterized queries. Never build SQL by joining strings.
- No passwords or API keys in code. Use environment variables.
- Never commit `.env` files.

## Testing
- Each service has its own tests.
- Cover success, failure and edge cases.
- Every bug fix comes with a test.
- Never delete or weaken a test just to make it pass.

## Git
- One commit, one purpose.
- Commit messages say what changed and why.
- Never mix restructuring and logic changes in the same commit.

## Agent Workflow

Before coding:
- Read `PROGRESS.md` if it exists, then read the related code.
- For large changes, propose a plan and wait for approval.
- If the request is unclear, ask instead of guessing.

While coding:
- Only change what the task needs.
- Look for a suitable folder before creating a new one.
- Ask before adding a library, deleting files or changing the database schema.

After coding:
- Check the files and folders you touched against the Size Limits.
- Build and run the tests.
- Report what changed and what was not verified. Never claim something works without running it.
- Update `PROGRESS.md`: done, in progress, next.
- Update `README.md` if setup or usage changed.

## Project Review
- When a feature is finished, check the whole project against the Size Limits and Folder Structure.
- If any part is still large, list it and propose how to split it further.
- Wait for approval before moving files.
- Split one part at a time, then build and run the tests.
