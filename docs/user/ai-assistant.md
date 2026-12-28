# AI assistant

Signed-in users get a Gemini chat panel on every Monica page. Open it with the round Monica button in the lower right corner.

## Key

An administrator, or any signed-in user on this personal instance, enters the Google Gemini API key in Settings. The field is masked like a password. After save, the browser never receives the stored key back. Leave the field blank on later visits to keep the current key.

The key is stored encrypted on the server. `GEMINI_API_KEY` in the environment is only a fallback.

## Chat

The panel shows the greeting **What can I help you today?** as soon as it opens, then loads the saved conversation.

- **Enter** sends the question.
- **Shift+Enter** starts a new line.
- **Send** also submits the question.

After send, the question stays in the transcript and the panel shows **Thinking…**. The reply streams in as Gemini produces it. If the assistant looks up records, the panel shows **Checking your records…**.

The assistant asks for confirmation before it writes contacts or other records.

## When Gemini is busy

Monica calls Google's Gemini API. A `503` or `429` reply comes from Gemini, not from the Monica web server. Google uses `503 UNAVAILABLE` when the model is under high demand. The message is usually: spikes in demand are temporary, try again later.

Monica retries a busy Gemini reply up to three times. If Gemini is still busy, the panel shows **Gemini is busy. Try again in a moment.** The question stays in the box so it can be sent again.

A timeout means Gemini did not answer before Monica stopped waiting. Send the question again after a short wait.
