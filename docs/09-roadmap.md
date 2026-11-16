# 09 — Roadmap

These features come from the original specification or from gaps visible in the code. They are listed for reference, not as commitments. Problems in the existing code are tracked separately in [ISSUES.md](ISSUES.md).

| Feature | Notes |
| --- | --- |
| Live timer | Start, stop and resume with one running timer per user. The `running` time entry status is already in the enum |
| Jira sync driver | Implement `syncTimeEntry()` and define the configuration keys |
| Connection test for drivers | Requires passing the configuration to `testConnection()`, see [ISSUES.md](ISSUES.md#integrations) |
| Private projects | Restrict queries to members when `visibility` is private |
| Separate cost and revenue | Today they are the same figure; a cost rate per user would make margin analysis possible |
| Project budget column | The column on the project list is commented out |
| Workspace settings | The `settings` JSON column exists but nothing reads it; the budget thresholds could move there to become per-workspace |
