// Shared chat script for recruiters and job seekers.
// It reads its settings from the #chat element drawn by render_chat_page().
// Messages are loaded with AJAX polling and are always inserted with textContent (never innerHTML).

(function () {
    const chat = document.getElementById("chat");

    if (!chat) {
        return;
    }

    const endpoint = chat.dataset.endpoint;
    const applicationId = chat.dataset.applicationId;
    const POLL_MS = 5000;

    const listEl = chat.querySelector(".rc-chat-messages");
    const stateEl = chat.querySelector(".rc-chat-state");
    const noticeEl = chat.querySelector(".rc-chat-notice");
    const errorEl = chat.querySelector(".rc-chat-error");
    const form = chat.querySelector(".rc-chat-form");
    const input = form.querySelector("textarea");
    const sendButton = form.querySelector("button");

    let lastId = 0;
    let loaded = false;
    let canSend = true;
    let loading = false;

    function showState(text) {
        stateEl.textContent = text;
        stateEl.hidden = text === "";
    }

    function showError(text) {
        errorEl.textContent = text;
        errorEl.hidden = text === "";
    }

    function setCanSend(allowed, notice) {
        canSend = allowed;
        input.disabled = !allowed;
        sendButton.disabled = !allowed;
        noticeEl.textContent = notice || "";
        noticeEl.hidden = allowed || !notice;
    }

    function addMessage(message) {
        const bubble = document.createElement("div");
        bubble.className = "rc-bubble " + (message.mine ? "rc-bubble-mine" : "rc-bubble-theirs");

        const text = document.createElement("div");
        text.className = "rc-bubble-text";
        text.textContent = message.body;

        const time = document.createElement("div");
        time.className = "rc-bubble-time";
        time.textContent = message.time;

        bubble.appendChild(text);
        bubble.appendChild(time);
        listEl.appendChild(bubble);
    }

    function applyData(data) {
        const nearBottom = listEl.scrollHeight - listEl.scrollTop - listEl.clientHeight < 80;

        data.messages.forEach(function (message) {
            if (message.message_id > lastId) {
                addMessage(message);
                lastId = message.message_id;
            }
        });

        loaded = true;
        showError("");
        showState(lastId === 0 ? "No messages yet." : "");
        setCanSend(data.can_send, data.notice);

        if (nearBottom) {
            listEl.scrollTop = listEl.scrollHeight;
        }
    }

    async function fetchMessages(force) {
        if (!force && (loading || document.hidden)) {
            return;
        }

        loading = true;

        try {
            const url = endpoint
                + "?action=fetch&application_id=" + encodeURIComponent(applicationId)
                + "&after_id=" + lastId;
            const response = await fetch(url, { headers: { "Accept": "application/json" } });
            const data = await response.json();

            if (!response.ok || !data.ok) {
                throw new Error(data.error || "Request failed.");
            }

            applyData(data);
        } catch (error) {
            if (!loaded) {
                showState("Could not load messages. Retrying...");
            } else {
                showError("Connection problem. Retrying...");
            }
        } finally {
            loading = false;
        }
    }

    form.addEventListener("submit", async function (event) {
        event.preventDefault();

        const body = input.value.trim();

        if (body === "" || !canSend) {
            return;
        }

        sendButton.disabled = true;

        try {
            const params = new URLSearchParams({
                action: "send",
                application_id: applicationId,
                body: body
            });
            const response = await fetch(endpoint, { method: "POST", body: params });
            const data = await response.json();

            if (!response.ok || !data.ok) {
                throw new Error(data.error || "The message was not sent.");
            }

            input.value = "";
            showError("");
            await fetchMessages(true);
        } catch (error) {
            showError(error.message);
        } finally {
            sendButton.disabled = !canSend;
            input.focus();
        }
    });

    input.addEventListener("keydown", function (event) {
        if (event.key === "Enter" && !event.shiftKey) {
            event.preventDefault();
            form.dispatchEvent(new Event("submit", { cancelable: true }));
        }
    });

    document.addEventListener("visibilitychange", function () {
        if (!document.hidden) {
            fetchMessages(false);
        }
    });

    fetchMessages(true);
    setInterval(function () {
        fetchMessages(false);
    }, POLL_MS);
})();
