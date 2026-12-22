# RUNALYZE issue #952 · Choose license

The [v4.3.0 README](https://github.com/Runalyze/Runalyze/blob/8d0fa7c0539cefac929b233a737fb5142f20490a/README.md#L59-L61)
directs readers to [upstream issue #952](https://github.com/Runalyze/Runalyze/issues/952).
It also [identifies the two main developers](https://github.com/Runalyze/Runalyze/blob/8d0fa7c0539cefac929b233a737fb5142f20490a/README.md#L12),
`laufhannes` and `mipapo`. GitHub returned HTTP 410 for the issue and its
comments on 2026-12-22 because issues were disabled. This record preserves
the key statements from public GitHub events. It is a summary, and the archive
may omit edits or other events.

## What the developers said

On 2018-02-22, `avanc` asked whether changing the code and sharing it again
was allowed (comment `367774511`). At 18:40:34 UTC, `laufhannes` replied
(comment `367778823`):

> As said above, it was planned to use AGPL. If you want to set up a fork and share your changes, do so.

The reply supports sharing changes in a fork. It does not specify an AGPL
version or say that the speaker had authority to license every contribution.
See [the scope of this fork's license](../../LICENSING.md).

## Timeline

Dates and times are UTC. The IDs identify the original GitHub comments.

| Date and time | Author | Comment ID | Summary |
| --- | --- | --- | --- |
| 2014-08-20 18:47:16 | mipapo | Opening event | The archive entry contains no opening text. |
| 2015-08-06 08:20:25 | laufhannes | `128287528` | Described the goals of keeping premium features possible and encouraging commercial users to contribute back. |
| 2015-10-21 13:31:29 | laufhannes | `149895426` | Announced a decision to use the AGPL and plans for a contributor license agreement (CLA). |
| 2016-09-30 22:12:06 | mipapo | `250864406` | Reported that the CLA still needed to be written. |
| 2018-02-22 18:18:35 | mipapo | `367772312` | Said the announcement had been revised to describe free download availability. |
| 2018-02-22 18:26:13 | avanc | `367774511` | Asked about modifying and sharing the code. |
| 2018-02-22 18:40:34 | laufhannes | `367778823` | Described the AGPL as planned and encouraged a fork and sharing changes. |
| 2018-05-01 15:10:54 | mipapo | `385695306` | Responded to a question about licensing version 4.3 by saying no license would be added. |

A [separate Reddit discussion on 2022-07-31](https://www.reddit.com/r/Runalyze/comments/wclsig/license_of_open_source_version/)
also contains a reply declining to add a license. This is a secondary source.

## Verify the record

1. Run [upstream-952.sql](upstream-952.sql) in the [ClickHouse SQL Playground](https://sql.clickhouse.com/).
2. Match the repository, author, timestamp and comment ID. Double-click a
   truncated `body` cell to read the full text.
3. For an independent check, use [GH Archive](https://www.gharchive.org/).
   Download the hourly file for the UTC timestamp and match
   `payload.issue.number` and `payload.comment.id`. The three key files are
   [2015-10-21 13:00](https://data.gharchive.org/2015-10-21-13.json.gz),
   [2018-02-22 18:00](https://data.gharchive.org/2018-02-22-18.json.gz) and
   [2018-05-01 15:00](https://data.gharchive.org/2018-05-01-15.json.gz).
