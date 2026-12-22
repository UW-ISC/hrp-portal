<?php defined('ABSPATH') or die('Access denied.'); ?>
<section class="wdt-tabella-conversation" <?php echo $wdtTabellaStatus['available'] ? '' : 'hidden'; ?> aria-label="<?php esc_attr_e('Chat with Tabella AI', 'wpdatatables'); ?>">
    <header><h2 <?php echo !empty($wdtTabellaDashboard) ? 'class="screen-reader-text"' : ''; ?>><?php esc_html_e('Let’s shape your idea', 'wpdatatables'); ?></h2><button type="button" class="wdt-chat-reset"><?php esc_html_e('New conversation', 'wpdatatables'); ?></button></header>
    <div class="wdt-chat-log" role="log" aria-live="polite" aria-relevant="additions">
        <article class="wdt-chat-message" data-role="assistant"><strong><?php esc_html_e('Tabella AI', 'wpdatatables'); ?></strong><p><?php esc_html_e('We’re connected! Tell me what you’d like to build. I’ll help you clarify the idea, answer questions and prepare a draft we can review together. Where shall we start?', 'wpdatatables'); ?></p></article>
    </div>
    <div class="wdt-chat-suggestions">
        <?php foreach ([\WPDataTables\Services\Tabella\Edition::supports('manual_tables') ? __('Create a small demo table', 'wpdatatables') : __('Create a small Simple table', 'wpdatatables'), __('Help me use a file or link', 'wpdatatables'), __('Create a chart from my tables', 'wpdatatables')] as $wdtChatIndex => $wdtChatIdea) : ?><button type="button" data-prompt="<?php echo esc_attr($wdtChatIdea); ?>"><span aria-hidden="true"><?php echo ['✨', '🧩', '📊'][$wdtChatIndex]; ?></span> <?php echo esc_html($wdtChatIdea); ?></button><?php endforeach; ?>
    </div>
    <p class="wdt-chat-progress" role="status"></p>
    <?php if (empty($wdtTabellaDashboard)) : ?><form class="wdt-chat-form"><label class="screen-reader-text" for="wdt-browse-chat-reply"><?php esc_html_e('Message Tabella AI', 'wpdatatables'); ?></label><textarea id="wdt-browse-chat-reply" placeholder="<?php esc_attr_e('Reply to Tabella AI…', 'wpdatatables'); ?>" rows="2" maxlength="4000" required></textarea><div class="wdt-browse-chat-actions"><label class="wdt-chat-model-label"><span class="screen-reader-text"><?php esc_html_e('Text model', 'wpdatatables'); ?></span><select class="wdt-chat-model"></select></label><button type="submit"><?php esc_html_e('Send message', 'wpdatatables'); ?> ↑</button></div></form><?php endif; ?>
</section>
