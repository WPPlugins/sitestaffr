/**
 * #701, #766: the Form tab's other-language rows, with no DOM in it so `node --test` can run it.
 *
 * ⚠️ A deliberate second implementation of the server's Spanish wording
 * (SiteStaffr_Form_Fields::resolve_spanish(), derive_question_es(), and
 * SiteStaffr_Buttons::lead_into_first_question(), and resolve_in() for every other language). The owner has to see the question a Spanish
 * page will ask while they type, and a round trip per keystroke is the only alternative. It is
 * only ever used to DISPLAY; what a visitor reads still comes from PHP. The words themselves
 * are not written here: the server sends the Spanish type table and opener words.
 * tests/unit/form-language-admin-701.test.js runs both on the same cases.
 */
(function (root) {
	'use strict';

	var LIST_ALOUD_MAX = 6;
	var ES_QUESTION_START = /^(qu[eé]|cu[aá]l(es)?|cu[aá]ndo|d[oó]nde|c[oó]mo|cu[aá]nt[oa]s?|qui[eé]n(es)?|por qu[eé]|tienes|tiene|hay|puedes|necesitas|quieres|prefieres)(?=[\s,.!?]|$)/i;

	function trim(text) {
		return String(text === undefined || text === null ? '' : text).replace(/^\s+|\s+$/g, '');
	}

	function squash(text) {
		return trim(String(text === undefined || text === null ? '' : text).replace(/\s+/g, ' '));
	}

	function sameWords(a, b) {
		a = squash(a).toLowerCase();
		return a !== '' && a === squash(b).toLowerCase();
	}

	function ucFirst(text) {
		return text.charAt(0).toUpperCase() + text.slice(1);
	}

	// "Nombre" becomes "nombre"; "WhatsApp" and "DNI" keep their shape.
	function lcFirst(text) {
		var rest = text.slice(1);
		if (rest !== rest.toLowerCase()) {
			return text;
		}
		return text.charAt(0).toLowerCase() + rest;
	}

	function displayLabel(label) {
		var out = squash(String(label || '').replace(/^\s*(their|your|the\s+visitor'?s|visitor'?s)\s+/i, ''));
		return out ? ucFirst(out) : '';
	}

	function asSpanishQuestion(flat) {
		flat = trim(flat);
		if (/\?$/.test(flat)) {
			return flat.indexOf('¿') === 0 ? flat : '¿' + ucFirst(flat);
		}
		return flat.indexOf('¿') === 0 ? flat + '?' : flat;
	}

	function isSentence(flat) {
		return /[?.!]$/.test(flat) || flat.indexOf('¿') === 0 || ES_QUESTION_START.test(flat) || flat.split(/\s+/).length >= 4;
	}

	function deriveQuestion(label, typeId) {
		var flat = squash(label);
		if (flat === '') {
			return '';
		}
		if (/\?$/.test(flat) || flat.indexOf('¿') === 0) {
			return asSpanishQuestion(flat);
		}
		if (ES_QUESTION_START.test(flat)) {
			return '¿' + ucFirst(flat.replace(/[.!]+$/, '')) + '?';
		}
		if (isSentence(flat)) {
			return ucFirst(/[.!]$/.test(flat) ? flat : flat + '.');
		}
		var noun = lcFirst(flat);
		if (typeId === 'choice') {
			return '¿Qué ' + noun + ' prefieres?';
		}
		return /^(tu|su|el|la|los|las)\s/i.test(noun) ? '¿Cuál es ' + noun + '?' : '¿Cuál es tu ' + noun + '?';
	}

	/** Mirrors SiteStaffr_Form_Fields::with_options(). */
	function withOptions(question, options, or, lang) {
		var list = [];
		(options || []).forEach(function (option) {
			option = trim(option);
			if (option) {
				list.push(option);
			}
		});
		question = trim(question);
		if (!list.length || list.length > LIST_ALOUD_MAX || !question) {
			return question;
		}
		var wide = lang === 'ja' || lang === 'zh';
		var comma = wide ? '、' : (lang === 'ar' || lang === 'fa' ? '، ' : ', ');
		var gap = wide ? '' : ' ';
		var named = list.length === 1 ? list[0] : list.slice(0, -1).join(comma) + gap + or + gap + list[list.length - 1];
		// The question keeps its own mark: "?", or the full-width and Arabic ones (#766), and French its space before it (#806).
		var m = /(\s*)([?？؟])$/.exec(question);
		var space = m ? m[1] : '';
		var mark = m ? m[2] : '?';
		return question.replace(/\s*[?？؟]+$/, '') + (wide ? '：' : space + ': ') + named + space + mark;
	}

	function ownWords(field, lang) {
		var slot = field && field.i18n && field.i18n[lang] ? field.i18n[lang] : {};
		return {
			label: typeof slot.label === 'string' ? trim(slot.label) : '',
			options: Array.isArray(slot.options) ? slot.options : []
		};
	}

	function mainOptions(field) {
		var out = [];
		((field && field.settings && field.settings.options) || []).forEach(function (option) {
			option = trim(option);
			if (option) {
				out.push(option);
			}
		});
		return out;
	}

	/**
	 * A field on a Spanish page: { label, question, derived }. `derived` is true when the owner
	 * wrote no Spanish label, so the row shows what the server will show in gray.
	 */
	function resolveSpanish(field, enTypes, esTypes) {
		field = field || {};
		var typeId = enTypes[field.type] ? field.type : 'text';
		var type = enTypes[typeId] || {};
		var es = esTypes[typeId] || { label: type.label || '', phrase: '', question: '' };
		var own = ownWords(field, 'es');

		var raw = own.label !== '' ? own.label : trim(field.label);
		if (raw === '') {
			raw = es.label;
		}
		var renamed = !sameWords(raw, type.label) && !sameWords(raw, es.label);

		var label = renamed ? displayLabel(raw) : es.label;
		var question = renamed ? deriveQuestion(raw, typeId) : es.question;

		if (typeId === 'checkbox') {
			question = renamed ? asSpanishQuestion(raw) : es.question;
		} else if (typeId === 'choice') {
			var values = mainOptions(field);
			var shown = values.map(function (value, i) {
				var word = own.options[i] !== undefined ? trim(own.options[i]) : '';
				return word !== '' ? word : value;
			});
			question = withOptions(question, shown, 'o');
		}

		return { label: label, question: question, derived: own.label === '' };
	}

	/** Mirrors SiteStaffr_Form_Fields::as_question(). */
	function asQuestion(raw, mark) {
		var flat = squash(raw);
		if (flat === '' || /[?？؟.!。！]$/.test(flat)) {
			return flat;
		}
		return flat.split(' ').length >= 4 ? flat + '.' : flat + mark;
	}

	/**
	 * A field on a page in any other language SiteStaffr carries (#766), mirroring
	 * SiteStaffr_Form_Fields::resolve_in(): { label, question, derived }.
	 */
	function resolveIn(field, enTypes, langTypes, lang, or) {
		field = field || {};
		var typeId = enTypes[field.type] ? field.type : 'text';
		var type = enTypes[typeId] || {};
		var words = (langTypes || {})[typeId] || { label: type.label || '', phrase: '', question: '' };
		var own = ownWords(field, lang);

		var raw = own.label !== '' ? own.label : trim(field.label);
		if (raw === '') {
			raw = words.label;
		}
		var renamed = !sameWords(raw, type.label) && !sameWords(raw, words.label);
		var mark = /[?？؟]$/.test(words.question || '') ? words.question.slice(-1) : '?';

		var label = renamed ? displayLabel(raw) : words.label;
		var question = renamed ? asQuestion(raw, mark) : words.question;

		if (typeId === 'choice') {
			var values = mainOptions(field);
			var shown = values.map(function (value, i) {
				var word = own.options[i] !== undefined ? trim(own.options[i]) : '';
				return word !== '' ? word : value;
			});
			question = withOptions(question, shown, or || 'or', lang);
		}

		return { label: label, question: question, derived: own.label === '' };
	}

	/** Mirrors SiteStaffr_Buttons::lead_into_first_question(): "<opening> To start, <question>". */
	function leadIntoFirstQuestion(opening, question, words, lang) {
		words = words || {};
		opening = trim(opening);
		question = trim(question);
		if (/[?？؟]$/.test(opening)) {
			return opening;
		}
		if (question === '') {
			return then(opening, words.first_detail || 'Let me take a few quick details. What should I put down first?');
		}
		var toStart = words.to_start || 'To start, %s';
		if (/[:：]\s*%s/.test(toStart) && /[:：]/.test(question)) {
			return then(opening, question);
		}
		if (lang === 'de') {
			return then(opening, toStart.replace('%s', question));
		}
		if (lang === 'tr') {
			question = question.replace(/^İ(?!\p{Lu})/u, 'i').replace(/^I(?!\p{Lu})/u, 'ı');
		}
		if (question.indexOf('¿') === 0) {
			var rest = question.slice(1);
			if (!/^[A-Z]{2}/.test(rest)) {
				question = '¿' + rest.charAt(0).toLowerCase() + rest.slice(1);
			}
		} else if (!/^(I\b|\p{Lu}{2})/u.test(question)) {
			question = question.charAt(0).toLowerCase() + question.slice(1);
		}
		return then(opening, toStart.replace('%s', question));
	}

	/** Mirrors SiteStaffr_Text::then(): no space after a full-width stop. */
	function then(first, second) {
		first = trim(first);
		second = trim(second);
		if (!first || !second) {
			return first + second;
		}
		return first + (/[。！？]$/.test(first) ? '' : ' ') + second;
	}

	/** The second-language options as the textarea shows them: one per main option, '' where none. */
	function optionsForEditing(main, slot) {
		var own = slot && Array.isArray(slot.options) ? slot.options : [];
		return main.map(function (_, i) {
			return own[i] !== undefined ? trim(own[i]) : '';
		});
	}

	/** Lines back to positional options. A blank line keeps its place; extra lines are dropped. */
	function optionsFromLines(text, main) {
		return String(text || '').split(/\r\n|\r|\n/).map(trim).slice(0, main.length);
	}

	/** The main options as the server keeps them: trimmed, no blanks, no exact repeats. */
	function uniqueOptions(options) {
		var out = [];
		(options || []).forEach(function(option) {
			option = trim(option);
			if (option && out.indexOf(option) === -1) out.push(option);
		});
		return out;
	}

	/**
	 * Second-language options follow their main option by value when the main list changes. They are
	 * stored by position, so without this a deleted or moved main option shifts every word after it and
	 * a visitor's pick is recorded as a different answer.
	 */
	function remapOptions(oldMain, newMain, words) {
		var out = (newMain || []).map(function(option) {
			var at = (oldMain || []).indexOf(option);
			return at === -1 ? '' : trim((words || [])[at]);
		});
		while (out.length && out[out.length - 1] === '') out.pop();
		return out;
	}

	var api = {
		resolveSpanish: resolveSpanish,
		resolveIn: resolveIn,
		deriveQuestion: deriveQuestion,
		withOptions: withOptions,
		leadIntoFirstQuestion: leadIntoFirstQuestion,
		ownWords: ownWords,
		optionsForEditing: optionsForEditing,
		optionsFromLines: optionsFromLines,
		uniqueOptions: uniqueOptions,
		remapOptions: remapOptions
	};

	root.SiteStaffrFormLanguage = api;
	if (typeof module !== 'undefined' && module.exports) {
		module.exports = api;
	}
}(typeof window !== 'undefined' ? window : this));
