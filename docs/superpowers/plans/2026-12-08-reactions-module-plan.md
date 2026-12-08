# Reactions Module Implementation Plan

**Goal:** Like/dislike under articles and comments for verified readers.
**Spec:** [design](../specs/2026-12-08-reactions-module-design.md). Executed in one session.

## Global Constraints

- Only one schema change: the `reactions` table. No new permissions or dependencies.
- No global morph map (it would change stored audit/role types): `reactable_type` is the
  `ReactionTarget` enum (`article`, `comment`).
- `PUT` with `value` ∈ {1, -1, 0} (0 removes), so a repeated request is harmless.
- `MODULE_REACTIONS` default false; limit 30 requests per minute per account.
- Props carry counts and the viewer's own vote only.

## Review Focus

1. Double click or retry: one row per user and target.
2. Vote on a pending, hidden or deleted comment, or a draft article: 404, no change.
3. Comment turned into a placeholder, or article force deleted: its votes are gone.
4. 429 or network failure: the count returns to the server value, no error modal.
5. A thread of many comments: summaries load in a fixed number of queries.

## Tasks

1. **Data and endpoints** — migration, `ReactionTarget`, `Reaction` + factory, `Module::Reactions`,
   `ReactionRepository::summaries(ReactionTarget, list<int>, ?User)`, `SetReaction` action,
   `ReactionController` (`reactions.article` `PUT /articles/{slug}/reaction`,
   `reactions.comment` `PUT /comments/{comment}/reaction`), `reactions` limiter.
   Test: `tests/Feature/Reactions/ReactionVoteTest.php` (red first).
2. **Props and clean-up** — `ReactionData {likes, dislikes, mine, url, signInUrl}`,
   `PublicArticleData::$reactions`, `CommentData::$reactions`, deletion of votes on comment and
   article removal, `ops:doctor` warning. Test: `tests/Feature/Reactions/ReactionPageTest.php`.
3. **UI** — DS primitive `ReactionBar` (optimistic local state, rollback), used in the article page
   and `CommentItem`; en/pl/de; component registry; a11y/behaviour test.
4. **Close** — env example, e2e config and one journey, panel docs, plan 20 status, ADR note,
   `make check`.
