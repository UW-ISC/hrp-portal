<?php

/**
 * @copyright © Melograno Venture Studio. All rights reserved.
 * @licence   See LICENCE.md for license details.
 */

namespace WPDataTables\Services\Ai;

/**
 * Counts successful AI requests per feature for usage tracking.
 *
 * The counts live in one non-autoloaded option that melograno/usage-tracker
 * reads at collect time and sends only when the site has opted in. Nothing
 * from the prompt or the AI response is stored.
 *
 * @package WPDataTables\Services\Ai
 */
class AiUsageService
{
    /** WP option read by the usage tracker (WpDataTablesFeatureTelemetry::AI_ACTIONS_OPTION). */
    const OPTION = 'wpdatatables_usage_ai_actions';

    /** POST /ai/generate-table — AI Table Generator. */
    const TABLE_GENERATOR = 'aiTableGenerator';

    /** POST /ai/suggest-chart — Chart Type Suggester. */
    const CHART_SUGGESTER = 'aiChartSuggester';

    /** POST /ai/query-assistant — SQL Query Assistant. */
    const SQL_ASSISTANT = 'aiSqlAssistant';

    /** POST /tabella/chat — Tabella AI chat reply. */
    const TABELLA_CHAT = 'tabellaChat';

    /**
     * Add one successful request to a feature's counter.
     *
     * @param string $feature One of the feature constants above.
     * @return void
     */
    public function record(string $feature): void
    {
        $counts = get_option(self::OPTION, []);
        if (!is_array($counts)) {
            $counts = [];
        }

        $counts[$feature] = (int) ($counts[$feature] ?? 0) + 1;
        update_option(self::OPTION, $counts, false);
    }
}
