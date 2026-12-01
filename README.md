# Site Log

A construction task tracker. It holds jobs and staged task lists, and keeps photos and files attached to each task.

**Live app:** https://claude.ai/artifact/KpWrayrg7ZLevym8hPJbkB

## What it does

- Jobs with task lists grouped by construction stage. Tick tasks off and track progress per stage and per job.
- Edit, add and delete tasks, with notes on each task.
- Take or upload photos and files (images, PDF, video, CSV, text) on each task.
  - Replace or delete attachments.
- A full-screen viewer with Previous/Next.
  - Double-click to open the file in a new window.
  - Download to open the file in Adobe or another app.
- Import a task list by pasting text or loading a `.txt` / `.csv` file (`stage, task, who`).

## Files

| File | Purpose |
|---|---|
| `index.html` | The whole app: one page, no build step. |
| `task-lists/6129-basement-suite.csv` | The 6129 Dansereau Crescent basement suite checklist, ready to import. |

## Important: where it saves

The app stores jobs, tasks and uploads through the claude.ai Artifact runtime (`window.claude`: `db`, `assets`, `downloads`, `user`). That runtime only exists when the page is opened from its claude.ai link.

If you open `index.html` straight from GitHub or from your computer, the page shows a "not connected" message and can't save anything. To test it fully, use the live link above.
