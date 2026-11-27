# Embedded question web services (local_embedquestionws)

Web service functions that let the Moodle app show questions embedded with
[filter_embedquestion](https://github.com/moodleou/moodle-filter_embedquestion) natively, using its
`<core-question>` component, instead of in an iframe.

The plugin uses the filter's own classes (`attempt`, `embed_id`, `embed_location`, `question_options`,
`utils`). This means the filter's events fire, and `report_embedquestion` (if installed) records the
attempts through its `attempt_storage`. Neither plugin is modified.

Requires filter_embedquestion 2026061600 or later, and Moodle 5.1 or later.

## Functions

All four functions are in the *Moodle mobile web service*. All are `write` and allow AJAX.

| Function | Parameters | What it does |
|---|---|---|
| `local_embedquestionws_get_question` | `showurl`, `forcerestart` (optional) | Finds or starts the attempt, the same as opening the iframe. |
| `local_embedquestionws_process` | `showurl`, `qubaid`, `slot`, `answers[]` (`name`, `value`) | Submits responses, the same as Check or Submit. |
| `local_embedquestionws_restart` | `showurl`, `qubaid`, `slot` | Starts again. As in the filter, this adds a **new slot to the same usage**, so the `qubaid` stays the same. |
| `local_embedquestionws_fill_correct` | `showurl`, `qubaid`, `slot` | Fills in the correct response. Needs the question `use` capability. |

`showurl` is the iframe `src` exactly as the filter output it. The token in it is checked the same way
`showquestion.php` checks it, so changing any parameter is rejected.

`answers` are the question form fields with their full names, for example `q123:1_answer`,
`q123:1_:sequencecheck` and `q123:1_-submit`.

Every function returns the same structure as the questions in `mod_quiz_get_attempt_data`
(`CoreQuestionQuestionWSData`), plus these fields:
- `qubaid`
- `finished`: show "Start again"
- `canfillcorrect`
- `behaviour`

## Attempt reuse

The filter itself keeps no attempts. When `report_embedquestion` is **not** installed, every
`get_question` call starts a new attempt, just as every page load does in the browser. The same attempt
is shared between the app and the website only when `report_embedquestion` is installed.

## Example

```sh
WS="https://example.com/webservice/rest/server.php?moodlewsrestformat=json"
read -rs TOKEN   # a mobile app token

curl -s "$WS" --data-urlencode "wstoken=$TOKEN" \
  --data-urlencode "wsfunction=local_embedquestionws_get_question" \
  --data-urlencode "showurl=$SHOWURL"

curl -s "$WS" --data-urlencode "wstoken=$TOKEN" \
  --data-urlencode "wsfunction=local_embedquestionws_process" \
  --data-urlencode "showurl=$SHOWURL" -d qubaid=123 -d slot=1 \
  --data-urlencode "answers[0][name]=q123:1_:sequencecheck" -d "answers[0][value]=1" \
  --data-urlencode "answers[1][name]=q123:1_answer" -d "answers[1][value]=1" \
  --data-urlencode "answers[2][name]=q123:1_-submit" -d "answers[2][value]=1"
```

## Known limitations

- If a random embed (`qid=*`) points at an empty category, `attempt::start_new_attempt_at_question()`
  calls `utils::report_if_error()`. That prints HTML and stops the request, so the client gets a
  response that isn't JSON. A specific question ID is checked before this point and gives a proper
  error.
- The website shows a "this question has changed" message. The web service doesn't return it.
