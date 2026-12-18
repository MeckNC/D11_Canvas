---
name: use-drupal-tools
description: >-
  Use for any drush tool:* call. Discover, inspect, and run Drupal Tool API
  operations (drupal/tool) with drush tool:search, tool:list, tool:info, and
  tool:run. Load it before the first call, when a tool:run call fails or returns
  less than expected, and when you look up a tool id to call over MCP
  (mcp_server_tool_bridge) or AI function calling (tool_ai_connector).
---

# Use Drupal Tool operations

A Tool operation is a plugin with a declared input and output contract. The
contract is introspectable as JSON Schema. Read it before you call the tool;
never infer input names or values from an example in a README or another skill.

Every command below runs through Drush. Prefix with `ddev`, `lando`, or
`vendor/bin/` as the project requires. Every command supports `--format=json`
for discovery and inspection, and `--json` for execution. Use those; the table
and markdown formats are for humans.

## 1. Find the operation

```bash
drush tool:search "canvas page" --format=json                   # keywords OR-ed over id, label, description
drush tool:search "canvas page" --match=and --operation=write --format=json
drush tool:list --operation=read --format=json                  # everything of one kind
drush tool:list --unmet=only                                    # what still needs configuring
```

`--format=json` prints one list, or `[]` when nothing matches. Each entry:

```json
{"id": "canvas_add_component", "label": "Add component", "description": "…",
 "operation": "write", "destructive": false, "requires_handle": false,
 "provider": "canvas_tools", "requirements": {"met": true, "message": null}}
```

Filter by `operation` before reading descriptions:

| Operation | Modifies state | Use it for |
| --- | --- | --- |
| `explain` | no | schemas, capabilities, "what can I build with" |
| `read` | no | current state, lookups |
| `transform` | no | derive a value; nothing persists |
| `write` | yes | create, update, delete |
| `trigger` | yes | side effects that are not entity writes (send, publish) |

Prefer an `explain` or `read` tool to answer a question. Reach for `write` and
`trigger` only when the task is to change something.

Check `requirements.met` before you pick a tool. `false` means the site is not
configured for it (a missing API key, a disabled module) and `message` says
what is missing. Running it will not help; report the message instead. Pass
`--unmet=hide` to leave those tools out of the listing.

`requires_handle: true` marks a tool that requires a content entity as a handle
printed by an earlier call, so it cannot be the first call of a chain. A tool
that only returns an entity, or whose entity input is optional, works in one
call. See "Chain entity tools" below.

## 2. Inspect before you run

```bash
drush tool:info canvas_add_component --format=json
```

The JSON carries:

- `input_schema`: a JSON Schema object. Build your `--input` from its
  `properties` and `required`. A property can carry `enum`, `minimum` /
  `maximum`, `format`, `pattern`, `const`, `examples`, nested `properties` for
  a map, and `items` for a list. When `enum` is present, those are the only
  valid values. When `examples` is present, copy its shape.
- `inputs`: one entry per input with `type`, `required`, and `locked`. Use it
  to spot locked inputs, which the schema also lists. A list input reports
  `type: list`; do not rely on its `multiple` flag, which stays false.
- `output_schema`: a JSON Schema object, shaped like `input_schema`. Its
  `properties` are what a successful run returns.
- `outputs`: one entry per output with `type` and `required`.
- `operation`, `destructive`, `requirements`: as in the listing.
- `permission`: the permission the tool declares, or `null`. Run as an account
  that holds it: `,` joins permissions that are all required, `+` ones of which
  any is enough. The two cannot be combined in one string. Holding it is not
  always sufficient; the tool can still deny.

Rules that follow from the contract:

- Pass every `required` input. Nothing fills them in for you.
- Skip `locked` inputs. They always take the default from the definition;
  passing one fails with `The <name> input is locked and cannot be changed.`
- A `type: list` input takes a JSON list. Build each element from the
  schema's `items`.
- `destructive: true` means the change may be hard to undo: the tool declared
  it, or it writes and declared nothing. Confirm intent first.

When a string input is an entity id or a machine name and the schema gives no
`enum` or `examples`, a sibling `explain` or `read` tool from the same module
lists what is valid. Search for it before you guess.

An input whose `type` is `entity`, or `entity:` with a content entity type,
takes a `handle:<uuid>` string printed by an earlier call in the same chain,
never an id (#3582977): an id, a map, or any string without the `handle:`
prefix fails with `<name>: This input must be an entity.` followed by
`Pass the handle an earlier call returned.` A `handle:` string that is not well
formed (truncated or mistyped) fails with `The handle "…" is not a valid handle.`
The `input_schema` already describes such an input as a handle string. See
"Chain entity tools". A config entity input, such as `entity:user_role`, takes
the entity's machine name instead, for example `--input=role=editor`. A name
that does not exist fails with `No user_role with the machine name "…" exists.`
A value that is not a string fails with `This input must be an entity.`
followed by `Pass the machine name of the user_role.`

`--format=markdown` prints the same data as tables, with a `Constraints`
column and a generated usage line. Use it to read; use `json` to act on.

## 3. Run it

```bash
drush tool:run canvas_add_component --uid=7 \
  --input='{"target_type":"page","target_id":"22","component_id":"sdc.mytheme.card"}' \
  --json
```

`--input` accepts one JSON object or repeated `key=value` pairs. Mixing is
fine; later values win. A `key=value` value that parses as JSON is decoded, so
`--input=limit=5` sets an integer, `--input=published=true` a boolean, and
`--input='props={"title":"Hi"}'` a map. Anything else is a string. An
`--input` that is neither a JSON object nor `key=value` exits `1` with
`Invalid input …`; nothing is silently dropped.

`--json` returns one line:

```json
{"success":true,"message":"Added component.","outputs":{"uuid":"…"}}
```

Branch on `success`. When the tool runs and fails, `message` holds the reason
and `outputs` holds whatever the tool returned with the failure, often
nothing; a required output may be missing. When
the command stops before running the tool, the document has `error` and
`error_type` instead of `message` and `outputs`:

```json
{"success":false,"error":"Access denied for tool 'canvas_publish_auto_saves': …","error_type":"access_denied"}
```

Branch on `error_type`:

| `error_type` | Cause | What to do |
| --- | --- | --- |
| `tool_not_found` | No tool has that id. | Search again. |
| `invalid_option` | `--uid` or `--input` did not parse. | Fix the option syntax. |
| `user_not_found`, `user_blocked` | The `--uid` account is missing or blocked. | Pick another account. |
| `invalid_input` | An input was rejected or failed validation. `error` names the input. | Fix the input against `input_schema`. |
| `access_denied` | The account may not run the tool with these inputs. | If you ran without `--uid`, rerun as the task's account. Otherwise report the reason. |
| `execution_failed` | A bug in the tool or the site, not the call. `error` names only the exception class. | Report it; do not retry. |

A failed result is not an error: it has `message` and no `error_type`.

Without `--json` the same data prints as `Success:` / `Failed:` lines followed
by an `Outputs:` block.

Exit codes are reliable: `0` for a successful result, `1` for an unknown tool,
invalid input or user, denied access, an execution error, or a failed result.
`tool:info` exits `1` for an unknown tool. A listing with no matches exits `0`.

Chain outputs into the next call. A `write` tool that creates something returns
its id or uuid; that value is the input to the next step, so capture it from the
JSON instead of re-reading state.

## 4. Run as the right user

`--uid` defaults to `0`, anonymous. Pass the account the task is on behalf of on
every call, including `read` tools:

```bash
drush tool:run canvas_publish_auto_saves --input='{"target_id":"22"}' --uid=7
```

Without `--uid`, most `write` and `trigger` tools fail with `access_denied` and
exit `1`. A `read` tool usually succeeds instead and returns only what anonymous
may see. When its message says items were hidden by access, rerun with `--uid`
before you report an empty or short result.

The inputs are validated before access is checked, so `access_denied` is a
permission problem, not a bad input. The message carries the tool's reason
when it gives one. When it does not, read the tool's `checkAccess()` or the
module's permissions.

A denial for the right account is the answer. Report it. Do not grant a role or
permission, unblock or switch the account, or fall back to core Drush, SQL, or
`php:eval` to get past it. Do not switch to `--uid=1` either; it hides the
permission problems the real caller will hit over MCP or in the UI.

## 5. Chain entity tools

Over Drush a content entity travels as a handle string: an entity output
prints `handle:<uuid>` and a hint naming the entity, and a tool with
`requires_handle: true` takes that handle as its entity input. Run every call of
the chain as the same `--uid`; a handle resolves only for the account that
created it. A handle holds the entity as it was when the call ran. If anything
else may have changed it, reload it with `tool_belt:entity_load_by_id` before
you edit it.

```bash
drush tool:run tool_belt:entity_stub --uid=7 --input=entity_type_id=node --input=bundle=article --json
# outputs.created_entity is "handle:…"; pass it on.
drush tool:run tool_belt:field_set_value --uid=7 --json \
  --input='{"entity":"handle:…","field_name":"title","value":[{"value":"Hello"}]}'
drush tool:run tool_belt:entity_save --uid=7 --json --input=entity=handle:…
```

Under `--json` the hints are in a `hints` list. A handle that does not resolve
(wrong account, or expired after a week) fails as `invalid_input`: rerun the
chain from its first call. Run as anonymous, a chain cannot work: each drush
process gets a new anonymous tempstore owner, and the command warns. Do not
work around a chain with `php:script` or `php:eval`; it skips the access checks
and event subscribers the tools rely on.

## Same operation, other invokers

The plugin id from `tool:list` is the operation's name everywhere:

- **MCP** via `mcp_server_tool_bridge`: each enabled `mcp_tool_config` entity
  exposes one Tool operation as an MCP tool with the same id and the same input
  names. If a tool is missing from the MCP tool list, check for that config
  entity before debugging the tool.
- **AI function calling** via `tool_ai_connector`: same id, same inputs.

Discover and inspect with Drush even when you will call over MCP. The Drush
output is the fuller view of the contract.

## Gotchas

- `tool:run --json` prints the same formatted outputs the MCP bridge sends:
  a timestamp as the `date-time` string `output_schema` describes, and a
  content entity as a handle.
- An entity never prints its fields. A declared content entity output prints
  as a handle and a declared config entity output as its machine name; any
  other entity, such as one nested in a free-form map, prints as a reference
  with its type, id, uuid and label. Read the id from the hint or the
  reference, or run a `read` tool for the fields you need.
- `requirements.met` is a configuration-time signal. Execution never checks it,
  so a tool with unmet requirements still runs and fails on its own terms.
- A tool id can carry a provider prefix, e.g. `tool_belt:entity_list`. Pass the
  whole string; the colon is part of the id.
- A `write` tool's effect may be staged, not live. Read the tool description for
  the publish or save step that makes it visible, and run that tool last.
