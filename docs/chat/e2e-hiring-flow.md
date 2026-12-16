# E2E hiring flow (task-wbs-015)

Chat-driven flow over existing talent tools:

1. **Search** — `candidates` tool (approved-fields filtered, task-wbs-016)
   returns ranked candidate UUIDs + evidence.
2. **Card** — `render_dynamic_ui` renders the candidate table/card using the
   canonical envelope (task-wbs-040; legacy flat keys preserved).
3. **Screening** — `screen_candidate` tool (inline) or async
   `ScreenCandidateJob` queue path (task-wbs-021, `SCREENING_ASYNC`) returns
   technical/cultural/overall scores (validated per task-wbs-022).
4. **Schedule interview** — `schedule_interview` tool validates the slot
   (future datetime, 15–240 min, phone/video/in-person), verifies the
   candidate exists, and returns a structured confirmation summary
   (task-wbs-010 contract) + canonical card. Proposal only — no interviews
   table/persistence yet; `proposal_id` is a correlation id.
5. **Final answer** — `final_answer` tool emits the summary/sections
   structured payload (task-wbs-010/011) referencing the scheduled slot.

Gap/follow-up: persisted interview records + calendar invites need an
`interviews` table (separate task); the tool currently returns a proposal.
