We want to implement the first version of Live Chat Session in the Talker app.

Goal:
Create a real-time conversation session where speech turns are captured, classified by speaker, transcribed, and shown live in a conversation timeline.

Important:
This is not full always-listening diarization yet.
For v1, implement a controlled live session that is reliable and easy to use.

Core behavior:
- user opens a live session
- user can capture speech turns in real time
- each turn is appended to the conversation
- speaker verification determines whether the turn is:
  - user
  - other
  - unknown
- user turns are interpreted
- other/unknown turns are transcript-only
- user turns can be corrected
- the session builds a live conversation history

Requirements:

1. Live session page / flow
Create the first version of a live session UI in the existing app.

UI should include:
- session header/status
- language selection
- hold-to-talk button for the user
- optional separate capture mode/button for “other speaker”
- conversation timeline
- clear speaker badges for each turn
- transcript confidence and speaker confidence where useful
- correction UI for user turns
- optional speak-aloud action for corrected/interpreted user turns

2. Controlled capture only
Do NOT implement full always-listening diarization yet.
Use a controlled capture flow first:
- push-to-talk
- or explicit start/stop capture for each turn

3. Pipeline integration
Reuse the existing pipeline where possible:
- audio normalization
- transcription
- speaker verification
- interpretation
- training example creation
- retrieval-backed interpretation
- language-aware behavior

4. Speaker behavior
- speaker_type=user => transcribe + interpret + correction/training flow
- speaker_type=other => transcribe only, save as context
- speaker_type=unknown => transcribe only, save as context
- only user turns create/update training examples

5. Session behavior
- live session should append turns in order
- keep session state in sync after each processed turn
- preserve language_id and speaker_type on each message
- support real session history display

6. Live UX
The timeline should make it obvious for each turn:
- who spoke
- raw transcript
- interpreted text if available
- whether the turn is confirmed / corrected / pending
- whether the turn is transcript-only context

7. Safety
- if speaker verification fails, classify as unknown
- if interpretation fails, keep raw transcript
- if recording is too short, do not upload; show a friendly message instead
- do not let non-user turns enter training memory

8. Keep it pragmatic
- do not overbuild real-time streaming infra if not needed
- controlled turn-by-turn live session is enough for v1
- prioritize a working end-to-end live experience

9. Tests
Add/update tests for:
- live user turn gets interpreted
- live non-user turn is transcript-only
- short/empty recording is rejected gracefully
- session timeline includes new turns in order
- corrections on live user turns still work
- training examples are only created for user turns

10. Verification
Run the relevant tests in the real project runtime using Sail.

After implementation, summarize:
- how live session capture works
- what UI was added
- how speaker classification affects the pipeline
- how user vs other turns are displayed
- what remains for future always-listening mode
