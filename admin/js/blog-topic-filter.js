/**
 * Pure helpers for the Upcoming Topics "For:" filter. Kept out of the jQuery
 * file so the rules are unit-tested (tests/unit/blog-topic-filter.test.js).
 */
(function (root) {
    function audienceOf(topic) {
        return String((topic && topic.audience) || '').trim();
    }

    function audienceOptions(topics) {
        var counts = {};
        (topics || []).forEach(function (topic) {
            var name = audienceOf(topic);
            if (name) { counts[name] = (counts[name] || 0) + 1; }
        });
        return Object.keys(counts)
            .map(function (name) { return { name: name, count: counts[name] }; })
            .sort(function (a, b) { return b.count - a.count || a.name.localeCompare(b.name); });
    }

    // Shown only when it helps: a business with one audience keeps the plain list.
    function shouldShowFilter(topics) {
        return audienceOptions(topics).filter(function (o) { return o.count >= 2; }).length >= 2;
    }

    // How many topics carry no audience at all — the "General" bucket. Zero
    // means offering that filter choice would only ever show an empty table.
    function generalCount(topics) {
        return (topics || []).filter(function (topic) { return !audienceOf(topic); }).length;
    }

    function filterTopics(topics, choice) {
        if (!choice) { return (topics || []).slice(); }
        return (topics || []).filter(function (topic) {
            return choice === '__general' ? !audienceOf(topic) : audienceOf(topic) === choice;
        });
    }

    var api = { audienceOptions: audienceOptions, shouldShowFilter: shouldShowFilter, filterTopics: filterTopics, generalCount: generalCount };
    if (typeof module !== 'undefined' && module.exports) { module.exports = api; }
    root.SitestaffrTopicFilter = api;
})(typeof window !== 'undefined' ? window : this);
