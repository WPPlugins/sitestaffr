/**
 * SiteStaffr Knowledge Search — client-side search module.
 *
 * Used by voice chat (DataChannel function call relay).
 * Sends query to WordPress AJAX, which embeds via middleware
 * and does local vector search, returning matching chunks.
 *
 * @since 1.8.0
 */
var SiteStaffrKnowledgeSearch = (function() {
    'use strict';

    var TIMEOUT_MS = 8000;

    /**
     * Rides along on every search result so the model's next turn keeps the
     * visitor's language.
     *
     * A function_call_output is the last thing in context before response.create,
     * which makes it the strongest lever available on the very next turn. Staging
     * 2026-08-23: a fully Spanish voice conversation flipped to English the instant
     * search_knowledge returned — English chunk text re-anchored the reply language
     * even though the prompt's CORE RULES already said to match the visitor. The
     * realtime mini model weights a short, adjacent reminder far more reliably than
     * a bullet buried in a long section.
     *
     * Present on every branch: an empty or failed search still produces a
     * visitor-facing turn, and that turn must stay in the visitor's language too.
     *
     * ⚠️ State it SYMMETRICALLY. The first version leaned on "these results are
     * English, so your reply is not", which holds only while the visitor speaks
     * something else. Loria Medical, prod, 2026-09-06: an English caller got two
     * post-search replies in Spanish and one in French. Never name a language
     * this reminder forbids.
     */
    var LANGUAGE_REMINDER = 'These results are website copy, usually in English. The source language never decides yours: reply in the SAME language the visitor has been speaking, exactly as before this search — if the visitor has been speaking English, reply in English. A search result is never a reason to change language in either direction.';

    /**
     * Get the knowledge search nonce from whichever widget data is available.
     */
    function getNonce() {
        return (window.sitestaffr_widget_data && window.sitestaffr_widget_data.knowledge_search_nonce)
            || (window.sitestaffr_button_data && window.sitestaffr_button_data.knowledge_search_nonce)
            || '';
    }

    /**
     * Get the AJAX URL from whichever widget data is available.
     */
    function getAjaxUrl() {
        return (window.sitestaffr_widget_data && window.sitestaffr_widget_data.ajax_url)
            || (window.sitestaffr_button_data && window.sitestaffr_button_data.ajax_url)
            || '';
    }

    /**
     * Search the knowledge base.
     *
     * @param {string} query      - The search query from the AI function call.
     * @param {number} maxResults - Maximum chunks to return (voice: 3, text: 5).
     * @param {number} postId     - Optional WordPress post ID to scope results to a single page.
     * @returns {Promise<object>}   Resolves with { success, chunks[] } or { success: false, error }.
     */
    function search(query, maxResults, postId) {
        var ajaxUrl = getAjaxUrl();
        var nonce = getNonce();

        if (!ajaxUrl) {
            return Promise.resolve({ success: false, error: 'No AJAX URL' });
        }
        if (!nonce) {
            return Promise.resolve({ success: false, error: 'No nonce' });
        }

        return new Promise(function(resolve) {
            var formData = new FormData();
            formData.append('action', 'sitestaffr_knowledge_search');
            formData.append('nonce', nonce);
            formData.append('query', query);
            formData.append('max_results', maxResults || 3);
            if (postId) {
                formData.append('post_id', postId);
            }

            var controller = new AbortController();
            var timeoutId = setTimeout(function() {
                controller.abort();
            }, TIMEOUT_MS);

            fetch(ajaxUrl, {
                method: 'POST',
                body: formData,
                signal: controller.signal,
            })
            .then(function(response) {
                clearTimeout(timeoutId);
                return response.json();
            })
            .then(function(data) {
                var chunks = (data.success && data.data && data.data.chunks) ? data.data.chunks : [];
                if (data.success && data.data && data.data.chunks) {
                    resolve({ success: true, chunks: data.data.chunks });
                } else if (data.success === false) {
                    // Server returned an explicit error (e.g. embed failed, nonce invalid).
                    var errMsg = (data.data && data.data.message) ? data.data.message : 'Server error';
                    resolve({ success: false, error: errMsg });
                } else {
                    resolve({ success: true, chunks: [] });
                }
            })
            .catch(function(err) {
                clearTimeout(timeoutId);
                resolve({ success: false, error: 'Search unavailable' });
            });
        });
    }

    /**
     * Format search results as a string for the AI function_call_output.
     *
     * @param {object} result - Result from search().
     * @returns {string} JSON string for DataChannel function_call_output.
     */
    function formatForFunctionOutput(result) {
        if (!result.success) {
            return JSON.stringify({
                error: result.error || 'Search unavailable',
                language_reminder: LANGUAGE_REMINDER,
            });
        }
        if (!result.chunks || result.chunks.length === 0) {
            return JSON.stringify({ results: [], language_reminder: LANGUAGE_REMINDER });
        }
        var formatted = result.chunks.map(function(chunk) {
            return {
                title: chunk.post_title || chunk.title || '',
                content: chunk.chunk_text || chunk.content || '',
            };
        });
        return JSON.stringify({
            results: formatted,
            reminder: 'Verify the chunk\'s listed items AND quantities exactly match the visitor\'s request before quoting any price. A chunk for a different quantity has a different price — do not use it. Never add individual prices together.',
            // The answer is generated right after this output, far from the prompt's
            // greeting rule: greeted back once in 8 sandbox calls (2026-09-25).
            greeting_reminder: 'If the visitor greeted you in their last message, greet them back in a word or two before answering.',
            language_reminder: LANGUAGE_REMINDER,
        });
    }

    return {
        search: search,
        formatForFunctionOutput: formatForFunctionOutput,
    };
})();
