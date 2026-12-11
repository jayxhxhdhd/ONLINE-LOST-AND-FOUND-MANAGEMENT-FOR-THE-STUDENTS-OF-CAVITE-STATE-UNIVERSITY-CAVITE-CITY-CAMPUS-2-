(() => {
  "use strict";

  const config = window.CAMPUS_CHATBOT_CONFIG || {};

  const createPublicWidget = () => {
    const root = document.createElement("div");
    root.className = "campus-chatbot";
    root.id = "campus-chatbot";
    root.innerHTML = `
      <section class="campus-chatbot-panel" id="campus-chatbot-panel" aria-label="ONLINE LOST AND FOUND" hidden>
        <header class="campus-chatbot-header">
          <div class="campus-chatbot-avatar" aria-hidden="true">✦</div>
          <div><strong>ONLINE LOST AND FOUND</strong><span>General help</span></div>
          <button class="campus-chatbot-close" id="campus-chatbot-close" type="button" aria-label="Close assistant">×</button>
        </header>
        <div class="campus-chatbot-messages" id="campus-chatbot-messages" aria-live="polite" aria-label="Chat messages">
          <article class="campus-chat-message assistant"><strong>Hello!</strong><p>I can explain the steps for reporting, claiming, finding, or checking an item.</p></article>
        </div>
        <div class="campus-chatbot-suggestions" id="campus-chatbot-suggestions" aria-label="Suggested questions">
          <button type="button" data-chatbot-prompt="How do I register?">How to register?</button>
          <button type="button" data-chatbot-prompt="How do I report an item?">How to report?</button>
          <button type="button" data-chatbot-prompt="How do I submit a claim?">How to claim?</button>
        </div>
        <form class="campus-chatbot-form" id="campus-chatbot-form">
          <label class="sr-only" for="campus-chatbot-input">Type your concern</label>
          <textarea id="campus-chatbot-input" name="message" rows="1" maxlength="1000" placeholder="Type your concern…" autocomplete="off"></textarea>
          <button type="submit" aria-label="Send message">➤</button>
        </form>
        <p class="campus-chatbot-note">Never share a password or private ownership proof.</p>
      </section>
      <button class="campus-chatbot-toggle" id="campus-chatbot-toggle" type="button" aria-expanded="false" aria-controls="campus-chatbot-panel"><span class="campus-chatbot-toggle-icon" aria-hidden="true">✦</span><span>Chat with us</span></button>
    `;
    document.body.append(root);
    return root;
  };

  const appendMessage = (messages, text, type = "assistant") => {
    const article = document.createElement("article");
    article.className = `campus-chat-message ${type}`;
    const paragraph = document.createElement("p");
    paragraph.textContent = text;
    article.append(paragraph);
    messages.append(article);
    messages.scrollTop = messages.scrollHeight;
    return article;
  };

  const renderItems = (messages, items) => {
    if (!Array.isArray(items) || items.length === 0) return;
    const list = document.createElement("div");
    list.className = "campus-chatbot-results";
    for (const item of items.slice(0, 8)) {
      const link = document.createElement("a");
      link.className = "campus-chatbot-result";
      link.href = `item-details.php?id=${encodeURIComponent(item.id)}`;

      const heading = document.createElement("div");
      heading.className = "campus-chatbot-result-heading";
      const title = document.createElement("strong");
      title.textContent = item.title || "Untitled item";
      const badge = document.createElement("span");
      badge.className = `campus-chatbot-result-badge ${item.item_type || ""}`;
      badge.textContent = item.item_type === "found" ? "Found" : "Lost";
      heading.append(title, badge);

      const meta = document.createElement("small");
      meta.textContent = `${item.category || "Other"} · ${item.location || "Location not listed"}`;
      const description = document.createElement("p");
      description.textContent = item.description || "Open to view the report details.";
      link.append(heading, meta, description);
      list.append(link);
    }
    messages.append(list);
    messages.scrollTop = messages.scrollHeight;
  };

  const renderSuggestions = (container, suggestions, sendPrompt) => {
    if (!Array.isArray(suggestions) || suggestions.length === 0) return;
    container.replaceChildren();
    for (const suggestion of suggestions.slice(0, 4)) {
      const button = document.createElement("button");
      button.type = "button";
      button.dataset.chatbotPrompt = suggestion;
      button.textContent = suggestion;
      button.addEventListener("click", () => sendPrompt(suggestion));
      container.append(button);
    }
  };

  const boot = () => {
    const root = document.querySelector("#campus-chatbot") || createPublicWidget();
    const panel = root.querySelector("#campus-chatbot-panel");
    const toggle = root.querySelector("#campus-chatbot-toggle");
    const close = root.querySelector("#campus-chatbot-close");
    const messages = root.querySelector("#campus-chatbot-messages");
    const suggestions = root.querySelector("#campus-chatbot-suggestions");
    const form = root.querySelector("#campus-chatbot-form");
    const input = root.querySelector("#campus-chatbot-input");
    if (!panel || !toggle || !close || !messages || !suggestions || !form || !input) return;

    const state = { csrfToken: String(config.csrfToken || ""), sending: false };
    const setOpen = (open) => {
      panel.hidden = !open;
      toggle.setAttribute("aria-expanded", String(open));
      if (open) window.setTimeout(() => input.focus(), 0);
    };
    const ensureCsrfToken = async () => {
      if (state.csrfToken) return state.csrfToken;
      const response = await fetch("api.php?action=current", { credentials: "same-origin" });
      const session = await response.json();
      state.csrfToken = String(session.csrfToken || "");
      return state.csrfToken;
    };
    const sendPrompt = (prompt) => {
      input.value = prompt;
      form.requestSubmit();
    };
    const sendMessage = async (message) => {
      if (state.sending || !message) return;
      state.sending = true;
      appendMessage(messages, message, "user");
      input.value = "";
      input.style.height = "";
      const typing = appendMessage(messages, "Typing…", "assistant typing");
      const submit = form.querySelector("button[type='submit']");
      if (submit) submit.disabled = true;
      try {
        const csrfToken = await ensureCsrfToken();
        const response = await fetch("chatbot-api.php", {
          method: "POST",
          credentials: "same-origin",
          headers: {
            "Content-Type": "application/json",
            ...(csrfToken ? { "X-CSRF-Token": csrfToken } : {})
          },
          body: JSON.stringify({ message })
        });
        const result = await response.json().catch(() => ({}));
        typing.remove();
        if (!response.ok) {
          appendMessage(messages, result.error || "I cannot access the assistant right now. Please try again.");
          return;
        }
        appendMessage(messages, result.reply || "I do not have an answer for that question yet.");
        renderItems(messages, result.items);
        renderSuggestions(suggestions, result.suggestions, sendPrompt);
      } catch (error) {
        typing.remove();
        console.error("ONLINE LOST AND FOUND chatbot request failed.", error);
        appendMessage(messages, "The assistant could not connect. Check that the PHP server is running and try again.");
      } finally {
        state.sending = false;
        if (submit) submit.disabled = false;
        input.focus();
      }
    };

    toggle.addEventListener("click", () => setOpen(panel.hidden));
    close.addEventListener("click", () => setOpen(false));
    document.addEventListener("click", (event) => {
      if (!panel.hidden && !root.contains(event.target)) setOpen(false);
    });
    document.addEventListener("keydown", (event) => {
      if (event.key === "Escape" && !panel.hidden) setOpen(false);
    });
    root.querySelectorAll("[data-chatbot-prompt]").forEach((button) => {
      button.addEventListener("click", () => sendPrompt(button.dataset.chatbotPrompt || ""));
    });
    input.addEventListener("input", () => {
      input.style.height = "auto";
      input.style.height = `${Math.min(input.scrollHeight, 112)}px`;
    });
    input.addEventListener("keydown", (event) => {
      if (event.key === "Enter" && !event.shiftKey) {
        event.preventDefault();
        form.requestSubmit();
      }
    });
    form.addEventListener("submit", (event) => {
      event.preventDefault();
      sendMessage(input.value.trim());
    });
  };

  if (document.readyState === "loading") {
    document.addEventListener("DOMContentLoaded", boot, { once: true });
  } else {
    boot();
  }
})();
