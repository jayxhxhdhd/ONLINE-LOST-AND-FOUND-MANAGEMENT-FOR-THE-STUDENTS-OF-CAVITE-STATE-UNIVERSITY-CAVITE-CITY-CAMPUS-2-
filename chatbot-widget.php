<?php
declare(strict_types=1);

function campus_render_chatbot(array $user, string $csrfToken): void
{
    static $rendered = false;
    if ($rendered) {
        return;
    }
    $rendered = true;
    $firstName = (string) ($user['first_name'] ?? $user['firstName'] ?? 'there');
    $role = (string) ($user['role'] ?? 'student');
    $roleLabel = $role === 'admin' ? 'School Admin assistant' : 'Student portal assistant';
    $config = [
        'csrfToken' => $csrfToken,
        'userName' => $firstName,
        'role' => $role,
        'authenticated' => true,
    ];
    ?>
    <div class="campus-chatbot" id="campus-chatbot">
      <section class="campus-chatbot-panel" id="campus-chatbot-panel" aria-label="ONLINE LOST AND FOUND" hidden>
        <header class="campus-chatbot-header">
          <div class="campus-chatbot-avatar" aria-hidden="true">✦</div>
          <div>
            <strong>ONLINE LOST AND FOUND</strong>
            <span><?= htmlspecialchars($roleLabel, ENT_QUOTES, 'UTF-8') ?></span>
          </div>
          <button class="campus-chatbot-close" id="campus-chatbot-close" type="button" aria-label="Close assistant">×</button>
        </header>
        <div class="campus-chatbot-messages" id="campus-chatbot-messages" aria-live="polite" aria-label="Chat messages">
          <article class="campus-chat-message assistant">
            <strong>Hi, <?= htmlspecialchars($firstName, ENT_QUOTES, 'UTF-8') ?>!</strong>
            <p>I can explain the steps for lost and found items, reports, claims, and campus concerns.</p>
          </article>
        </div>
        <div class="campus-chatbot-suggestions" id="campus-chatbot-suggestions" aria-label="Suggested questions">
          <button type="button" data-chatbot-prompt="Find a lost item">Find an item</button>
          <button type="button" data-chatbot-prompt="Check my report status">Report status</button>
          <button type="button" data-chatbot-prompt="How do I submit a claim?">How to claim?</button>
        </div>
        <form class="campus-chatbot-form" id="campus-chatbot-form">
          <label class="sr-only" for="campus-chatbot-input">Type your concern</label>
          <textarea id="campus-chatbot-input" name="message" rows="1" maxlength="1000" placeholder="Type your question…" autocomplete="off"></textarea>
          <button type="submit" aria-label="Send message">➤</button>
        </form>
        <p class="campus-chatbot-note">Do not share your password or private ownership proof.</p>
      </section>
      <button class="campus-chatbot-toggle" id="campus-chatbot-toggle" type="button" aria-expanded="false" aria-controls="campus-chatbot-panel">
        <span class="campus-chatbot-toggle-icon" aria-hidden="true">✦</span>
        <span>Chat with us</span>
      </button>
    </div>
    <script>
      window.CAMPUS_CHATBOT_CONFIG = <?= json_encode($config, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?>;
    </script>
    <script src="chatbot.js" defer></script>
    <?php
}
