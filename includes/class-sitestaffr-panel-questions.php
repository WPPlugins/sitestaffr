<?php
/**
 * Common questions for the chat panel's first screen (#395 spec decision 4.2). The owner's
 * own come first; open spots fill with what visitors ask most, then plain questions from the
 * site (#622). A conversation topic is worded the way the middleware's insights call asked it
 * (#672), so it reads right for any industry; the fixed rules here word only topics it has not
 * worded yet, and the filters still apply to both. Nothing here calls the middleware.
 *
 * @package SiteStaffr
 * @since   1.60.0
 */
if ( ! defined( 'ABSPATH' ) && ! defined( 'SITESTAFFR_PANEL_TEST' ) ) {
	exit;
}

class SiteStaffr_Panel_Questions {

	const TRANSIENT = 'sitestaffr_panel_questions';

	/** Pages that are never a visitor question. */
	const SKIP = '/^(home|homepage|about|about us|about\b.*faq|faq|faqs|blog|news|privacy|privacy policy|terms|terms of (use|service)|cookie.*|sitemap|cart|checkout|my account|account|log ?in|thank.*|contact|contact us|careers|jobs)$/i';

	/** Title pattern => the question it becomes. First match wins; order is priority. */
	const RULES = array(
		'/\b(book|appointment|schedul|reserv)/i'   => 'How do I book an appointment?',
		'/\b(pric|cost|rates?\b|fees?\b|quote)/i'  => 'How much does it cost?',
		'/\binsurance/i'                           => 'Which insurance do you take?',
		'/\bwarrant/i'                             => 'What does the warranty cover?',
		'/\bnew (patient|client|customer)/i'       => 'How do I get started as a new client?',
		'/\b(location|directions|find us|visit)/i' => 'Where are you located?',
	);

	/** A page about who the business serves (industry, category, "for X"), never a question the business answers (#822). Matched on the title, the path and the template. */
	const SERVES_TITLE = '/^(for|industr(y|ies)|who we (serve|help|work with)|sectors?)\b|\b(for|industr(y|ies))\s*:|\b(agenc(y|ies)|firms?|dentists|doctors|contractors|clinics|practices|companies|businesses|professionals|realtors|lawyers|attorneys|restaurants|retailers)$/i';
	const SERVES_PATH  = '#(^|/)(for|industr(y|ies)|category|categories|tag|who-we-serve|who-we-help|sectors?|segments?)(/|$)#i';

	/** Each topic as the middleware worded it for a visitor (#672): lowercase topic => question, '' for "not a question". Not autoloaded. */
	const WORDED_OPTION = 'sitestaffr_topic_questions';

	/** Topics whose wording is kept, the most recently worded ones. */
	const MAX_WORDED = 100;

	/** The longest worded question shown, in characters (the middleware caps at 80 too). */
	const MAX_WORDED_CHARS = 80;

	/** A topic counts once this many conversations had it: one conversation is one person, not "commonly asked". */
	const MIN_TOPIC_COUNT = 2;

	/** Topics that are something the visitor wanted done or nothing at all, never a question to start with. */
	const NOT_A_QUESTION = '/^(general|other|misc\w*|unknown|unclear|none|n\/?a|greeting|hello|hi|small talk|chit ?chat|spam|test\w*)\b|\b(call ?back|contact|message|follow[- ]?up|complaint|wrong number|jobs?|hiring|employment|login|password|off[- ]?topic|unrelated|irrelevant|not relevant)\b/i';

	/** Topic pattern => the question it becomes, before RULES. First match wins. */
	const TOPIC_RULES = array(
		'/\b(hours|opening|closing|open (today|now|late|on weekends?))\b/i' => 'What are your hours?',
		// "Payment options" is not "financing": a visitor asking how to pay must not see an offer the business may not make.
		'/\bpayment (options|methods)\b/i'                                    => 'What payment options do you have?',
		'/\b(financ|payment plans?\b|pay over time)/i'                        => 'Do you offer financing?',
		'/\bconsult/i'                                                        => 'How do I book a consultation?',
		'/\bwalk[- ]?ins?\b/i'                                                => 'Do you take walk-ins?',
		'/\bnew patients?\b/i'                                                => 'Are you taking new patients?',
		'/\b(address|parking)\b/i'                                            => 'Where are you located?',
		'/\b(estimates?|quotes?)\b/i'                                         => 'How do I get an estimate?',
		'/^(services?|services offered|offerings)$/i'                         => 'What services do you offer?',
		'/\bsame[- ]day\b/i'                                                  => 'Can I get in today?',
		'/\bemergenc/i'                                                       => 'Do you take emergencies?',
		'/\b(availability|openings?|next available)\b/i'                     => 'When is your next opening?',
		'/\bgift (cards?|certificates?)\b/i'                                  => 'Do you sell gift cards?',
		'/\bmemberships?\b/i'                                                 => 'Do you have memberships?',
		'/\b(specials?|promotions?|promos?|discounts?|deals|coupons?)\b/i'    => 'Do you have any specials?',
		'/^(recovery|downtime|healing)( time| period)?$|\b(recovery|healing) time\b/i' => 'How long is the recovery?',
		'/\b(side effects?|risks?)\b/i'                                       => 'Are there any side effects?',
		'/^(results?|before and after|expected results)$/i'                   => 'What results can I expect?',
	);

	/** A word before "pricing" that names no service ("General pricing", "Hours and pricing"). */
	const RULE_WORDS = '/^(general|service|services|treatment|treatments|our|your|the|my)$|\b(and|or|&)$/i';

	/** Words a topic label ends on that say nothing about what was asked ("Botox inquiry" is Botox). */
	const FILLER_TAIL = '/\s+(inquir(y|ies)|enquir(y|ies)|questions?|info|information|details)$/i';

	/** Brand names that keep their capitals mid-sentence (#622): lowercase key => how it is written. Each is a treatment or product a business offers. */
	const BRANDS = array(
		'botox'        => 'Botox',
		'dysport'      => 'Dysport',
		'xeomin'       => 'Xeomin',
		'jeuveau'      => 'Jeuveau',
		'daxxify'      => 'Daxxify',
		'juvederm'     => 'Juvederm',
		'restylane'    => 'Restylane',
		'radiesse'     => 'Radiesse',
		'sculptra'     => 'Sculptra',
		'kybella'      => 'Kybella',
		'coolsculpting' => 'CoolSculpting',
		'emsculpt'     => 'Emsculpt',
		'hydrafacial'  => 'HydraFacial',
		'morpheus8'    => 'Morpheus8',
		'ultherapy'    => 'Ultherapy',
		'thermage'     => 'Thermage',
		'fraxel'       => 'Fraxel',
		'latisse'      => 'Latisse',
		'ozempic'      => 'Ozempic',
		'wegovy'       => 'Wegovy',
		'mounjaro'     => 'Mounjaro',
		'zepbound'     => 'Zepbound',
		'invisalign'   => 'Invisalign',
		'lasik'        => 'LASIK',
	);

	/** Things a visitor owns and brings in: "Can you help with my brakes?" (#622). */
	const THINGS = '/^(brakes?|tires?|batter(y|ies)|engine|transmission|light|lights|ac|a\/c|hvac|furnace|heater|roof|windshield|alternator|starter|radiator|muffler|exhaust|suspension|pads|rotors|car|truck|vehicle|phone|screen|laptop|computer|toilet|drain|pipes|gutters|garage door)$/i';

	/** Conditions a visitor wants help with: "Can you help with acne scars?". Singular ones that count go plural. */
	const PROBLEMS = '/^(pain|loss|acne|wrinkles?|scars?|scarring|stains?|leaks?|issues?|problems?|noises?|damage|rosacea|cellulite|pigmentation|lines|migraines?|anxiety|insomnia|allerg(y|ies)|odor|mold)$/i';

	/** Services that are counted, so a bare singular reads wrong ("Do you offer oil change?"): singular => plural. */
	const COUNTED = array(
		'change'      => 'changes',
		'rotation'    => 'rotations',
		'inspection'  => 'inspections',
		'alignment'   => 'alignments',
		'replacement' => 'replacements',
		'facial'      => 'facials',
		'peel'        => 'peels',
		'injection'   => 'injections',
		'exam'        => 'exams',
		'implant'     => 'implants',
		'filling'     => 'fillings',
		'extraction'  => 'extractions',
		'crown'       => 'crowns',
		'veneer'      => 'veneers',
		'canal'       => 'canals',
		'tuck'        => 'tucks',
		'lift'        => 'lifts',
		'wash'        => 'washes',
		'tune-up'     => 'tune-ups',
		'checkup'     => 'checkups',
		'check-up'    => 'check-ups',
		'massage'     => 'massages',
		'haircut'     => 'haircuts',
		'session'     => 'sessions',
		'class'       => 'classes',
		'lesson'      => 'lessons',
		'test'        => 'tests',
		'screening'   => 'screenings',
		'transplant'  => 'transplants',
		'treatment'   => 'treatments',
		'wrap'        => 'wraps',
		'extension'   => 'extensions',
		'battery'     => 'batteries',
		'tire'        => 'tires',
		'brake'       => 'brakes',
	);

	/** Services that are not counted, so they read whole as they are: "Do you offer laser hair removal?". */
	const UNCOUNTED = '/(ing|tion|sion|therapy|plasty|ectomy|surgery|removal|repair|care|filler|work|ics|istry|puncture|color|maintenance)$/i';

	/** Words ending like an uncounted service that are not one ("Do you offer wedding?"). */
	const NOT_UNCOUNTED = '/^(wedding|building|ceiling|ring|thing|morning|evening|meeting|listing|question|location|transmission|medication|prescription)$/i';

	/**
	 * A page as title, path, template and body. An entry is a plain title or an array with any of those keys.
	 *
	 * @param string|array $entry Page title, or array{title:string,path?:string,template?:string,body?:string}.
	 * @return array{title:string,path:string,template:string,body:string}
	 */
	private static function page( $entry ) {
		$entry = is_array( $entry ) ? $entry : array( 'title' => $entry );
		return array(
			'title'    => trim( self::strip_tags( (string) ( isset( $entry['title'] ) ? $entry['title'] : '' ) ) ),
			'path'     => isset( $entry['path'] ) ? (string) $entry['path'] : '',
			'template' => isset( $entry['template'] ) ? (string) $entry['template'] : '',
			'body'     => isset( $entry['body'] ) ? (string) $entry['body'] : '',
		);
	}

	/** Whether the page describes who the business serves rather than what it offers (#822). */
	private static function serves( array $page ) {
		return (bool) preg_match( self::SERVES_TITLE, $page['title'] )
			|| (bool) preg_match( self::SERVES_PATH, $page['path'] )
			|| (bool) preg_match( '/industr|categor|archive|taxonomy/i', $page['template'] );
	}

	/**
	 * The rule's word must be in the body too, when the body is known (#822). GROUP_CONCAT stops at
	 * group_concat_max_len (1024 bytes by default), so a body that long is cut and proves nothing.
	 */
	private static function in_body( $pattern, array $page ) {
		$body = trim( $page['body'] );
		return '' === $body || strlen( $page['body'] ) >= 1000 || (bool) preg_match( $pattern, $body );
	}

	/**
	 * Page rows (title, post id, body) with each page's path and template filled in from WordPress.
	 *
	 * @param array $rows Rows from the knowledge table.
	 * @return array
	 */
	private static function pages_from_rows( $rows ) {
		$out = array();
		foreach ( is_array( $rows ) ? $rows : array() as $row ) {
			if ( ! is_array( $row ) ) {
				$out[] = $row;
				continue;
			}
			$id    = (int) ( isset( $row['post_id'] ) ? $row['post_id'] : 0 );
			$out[] = array(
				'title'    => isset( $row['post_title'] ) ? $row['post_title'] : '',
				'body'     => isset( $row['body'] ) ? $row['body'] : '',
				'path'     => ( $id && function_exists( 'get_page_uri' ) ) ? (string) get_page_uri( $id ) : '',
				'template' => ( $id && function_exists( 'get_page_template_slug' ) ) ? (string) get_page_template_slug( $id ) : '',
			);
		}
		return $out;
	}

	/**
	 * Turn page titles into at most three visitor questions. Pure: no WordPress calls.
	 *
	 * @param string[] $titles    Page titles, most useful first.
	 * @param bool     $has_hours Whether the Business Profile has hours (adds "What are your hours?").
	 * @return string[]
	 */
	public static function from_pages( array $titles, $has_hours ) {
		$out = array();
		foreach ( $titles as $entry ) {
			$page  = self::page( $entry );
			$title = $page['title'];
			if ( '' === $title || preg_match( self::SKIP, $title ) || self::serves( $page ) ) {
				continue;
			}
			$question = null;
			foreach ( self::RULES as $pattern => $text ) {
				if ( preg_match( $pattern, $title ) && self::in_body( $pattern, $page ) ) {
					$question = $text;
					break;
				}
			}
			if ( null === $question ) {
				// The title's own case (proper nouns survive) and a cut on a character, not a byte.
				$question = 'Tell me about ' . $title;
				$question = function_exists( 'mb_substr' ) ? mb_substr( $question, 0, 80 ) : substr( $question, 0, 80 );
			}
			if ( ! in_array( $question, $out, true ) ) {
				$out[] = $question;
			}
			if ( count( $out ) >= ( $has_hours ? 2 : 3 ) ) {
				break;
			}
		}
		if ( $has_hours ) {
			$out[] = 'What are your hours?';
		}
		return array_slice( $out, 0, 3 );
	}

	/**
	 * Turn conversation topics into at most three visitor questions (#615). Pure: no WordPress calls.
	 * A topic is the insights call's 1-4 word label ("Oil change", "Botox pricing"); the wording is
	 * a fixed rule set, never the model. Topics that are not something to ask (a callback, a greeting)
	 * and labels that are not plain English are left out.
	 *
	 * @param string[] $topics Topic labels, most common first.
	 * @return string[]
	 */
	public static function from_topics( array $topics ) {
		$out = array();
		foreach ( $topics as $topic ) {
			$question = self::topic_question( $topic );
			if ( null !== $question && ! in_array( $question, $out, true ) ) {
				$out[] = $question;
			}
			if ( count( $out ) >= 3 ) {
				break;
			}
		}
		return $out;
	}

	/**
	 * Topics with how many conversations had each, as questions with their counts (#622): topics that
	 * word the same ("Hours", "Saturday hours") add up, the most asked first. Pure.
	 *
	 * @param array<string,int>    $counts Topic label => conversations, any order.
	 * @param int                  $limit  How many questions at most.
	 * @param array<string,string> $worded From WORDED_OPTION (#672); a topic not in it is worded by the rules.
	 * @return array<int,array{question:string,count:int}>
	 */
	public static function from_topic_counts( array $counts, $limit, array $worded = array() ) {
		$sum   = array();
		$first = array();
		foreach ( $counts as $topic => $n ) {
			$key      = self::topic_key( (string) $topic );
			$question = array_key_exists( $key, $worded ) ? self::worded_question( (string) $topic, $worded[ $key ] ) : self::topic_question( (string) $topic );
			if ( null === $question ) {
				continue;
			}
			$sum[ $question ] = ( isset( $sum[ $question ] ) ? $sum[ $question ] : 0 ) + (int) $n;
			if ( ! isset( $first[ $question ] ) ) {
				$first[ $question ] = count( $first );
			}
		}
		$questions = array_keys( $sum );
		usort(
			$questions,
			static function ( $a, $b ) use ( $sum, $first ) {
				return $sum[ $b ] === $sum[ $a ] ? $first[ $a ] - $first[ $b ] : $sum[ $b ] - $sum[ $a ];
			}
		);
		$out = array();
		foreach ( array_slice( $questions, 0, max( 0, (int) $limit ) ) as $question ) {
			$out[] = array(
				'question' => $question,
				'count'    => $sum[ $question ],
			);
		}
		return $out;
	}

	/**
	 * One topic label as the question a visitor would ask (#622), or null. Visitors see these without
	 * the owner choosing them, so a label the rules cannot word well is left out rather than shown
	 * awkwardly: pages fill that spot instead. Pure.
	 *
	 * @param string $topic A 1-4 word label ("Oil change", "Lip filler pricing").
	 * @return string|null
	 */
	public static function topic_question( $topic ) {
		$topic = trim( preg_replace( '/\s+/', ' ', self::strip_tags( (string) $topic ) ) );
		// The panel's words are English: a Spanish label would read "Can you tell me about precios?".
		if ( '' === $topic || preg_match( '/[^\x20-\x7E]/', $topic ) || preg_match( self::SKIP, $topic ) || preg_match( self::NOT_A_QUESTION, $topic ) ) {
			return null;
		}
		$topic = trim( preg_replace( self::FILLER_TAIL, '', $topic ) );
		if ( '' === $topic ) {
			return null;
		}
		if ( preg_match( '/^(.+?)\s+(?:pricing|prices?|costs?|rates|fees)$/i', $topic, $m ) && ! preg_match( self::RULE_WORDS, $m[1] ) ) {
			return self::price_question( self::casing( $m[1] ) );
		}
		foreach ( self::TOPIC_RULES + self::RULES as $pattern => $text ) {
			if ( preg_match( $pattern, $topic ) ) {
				return $text;
			}
		}
		return self::about_question( self::casing( $topic ) );
	}

	/**
	 * A topic as the middleware worded it (#672), or null. The same filters as the rules hold, so the
	 * wording never brings back a callback, an off-topic chat or a label in another language, and the
	 * question itself must be a short plain-English question. Pure.
	 *
	 * @param string $topic    The topic label.
	 * @param mixed  $question The stored wording; '' means the middleware said it is not a question.
	 * @return string|null
	 */
	private static function worded_question( $topic, $question ) {
		$topic    = trim( preg_replace( '/\s+/', ' ', self::strip_tags( (string) $topic ) ) );
		$question = trim( preg_replace( '/\s+/', ' ', self::strip_tags( is_string( $question ) ? $question : '' ) ) );
		if ( '' === $topic || preg_match( self::SKIP, $topic ) || preg_match( self::NOT_A_QUESTION, $topic ) ) {
			return null;
		}
		if ( '' === $question || strlen( $question ) > self::MAX_WORDED_CHARS || preg_match( '/[^\x20-\x7E]/', $question ) || '?' !== substr( $question, -1 ) || str_word_count( $question ) < 3 ) {
			return null;
		}
		return $question;
	}

	/**
	 * Keep the middleware's wording for a topic (#672): the latest wording wins, '' included, and only
	 * the MAX_WORDED most recently worded topics are kept.
	 *
	 * @param string $topic    The stored topic label.
	 * @param string $question The topic as a visitor would ask it, or '' when it is not a question.
	 */
	public static function remember( $topic, $question ) {
		$key = self::topic_key( (string) $topic );
		if ( '' === $key ) {
			return;
		}
		$worded = get_option( self::WORDED_OPTION, array() );
		$worded = is_array( $worded ) ? $worded : array();
		unset( $worded[ $key ] );
		$worded[ $key ] = (string) $question;
		update_option( self::WORDED_OPTION, array_slice( $worded, -self::MAX_WORDED, null, true ), false );
	}

	/** A topic as WORDED_OPTION keys it: lowercase, single spaces. */
	private static function topic_key( $topic ) {
		return strtolower( trim( preg_replace( '/\s+/', ' ', (string) $topic ) ) );
	}

	/** "How much is Botox?", "How much does an oil change cost?", "How much are dermal fillers?"; null when unsure. */
	private static function price_question( $thing ) {
		$kind = self::kind( $thing );
		if ( 'counted' === $kind ) {
			return 'How much does ' . self::article( $thing ) . ' ' . $thing . ' cost?';
		}
		if ( 'plural' === $kind ) {
			return 'How much are ' . $thing . '?';
		}
		if ( in_array( $kind, array( 'brand', 'uncounted', 'word' ), true ) ) {
			return 'How much is ' . $thing . '?';
		}
		return null;
	}

	/** The question for a service, a thing or a condition; null when unsure. */
	private static function about_question( $topic ) {
		$head = self::head( $topic );
		if ( preg_match( self::THINGS, $head ) ) {
			return 'Can you help with my ' . $topic . '?';
		}
		if ( preg_match( self::PROBLEMS, $head ) ) {
			return 'Can you help with ' . self::plural( $topic, false ) . '?';
		}
		switch ( self::kind( $topic ) ) {
			case 'brand':
			case 'uncounted':
				return 'Do you offer ' . $topic . '?';
			case 'counted':
				return 'Do you offer ' . self::plural( $topic, true ) . '?';
			case 'plural':
			case 'word':
				return 'Can you tell me about ' . $topic . '?';
		}
		return null;
	}

	/**
	 * What a (cased) label names, by its last word: brand, counted (a singular that needs "a" or a
	 * plural), uncounted (reads whole), plural, word (one word nothing else knows), or '' (a longer
	 * label ending on a word nothing knows: unsure).
	 */
	private static function kind( $topic ) {
		$head = strtolower( self::head( $topic ) );
		if ( isset( self::BRANDS[ $head ] ) ) {
			return 'brand';
		}
		if ( isset( self::COUNTED[ $head ] ) ) {
			return 'counted';
		}
		if ( preg_match( self::UNCOUNTED, $head ) && ! preg_match( self::NOT_UNCOUNTED, $head ) ) {
			return 'uncounted';
		}
		if ( preg_match( '/[a-z]s$/', $head ) && ! preg_match( '/(ss|us|is)$/', $head ) ) {
			return 'plural';
		}
		return false === strpos( $topic, ' ' ) && ! preg_match( '/\b(and|or)\b|&/i', $topic ) ? 'word' : '';
	}

	/** The last word of a label. */
	private static function head( $topic ) {
		$words = explode( ' ', $topic );
		return (string) end( $words );
	}

	/** The label with its last word plural when it is a counted one ("oil changes", "roof leaks"). */
	private static function plural( $topic, $counted_only ) {
		$words = explode( ' ', $topic );
		$last  = strtolower( (string) end( $words ) );
		if ( isset( self::COUNTED[ $last ] ) ) {
			$words[ count( $words ) - 1 ] = self::COUNTED[ $last ];
		} elseif ( ! $counted_only && preg_match( '/^(leak|issue|problem|scar|wrinkle|stain|migraine)$/', $last ) ) {
			$words[ count( $words ) - 1 ] = $last . 's';
		}
		return implode( ' ', $words );
	}

	/** "a" or "an" before a word, by its first letter. */
	private static function article( $word ) {
		return preg_match( '/^(?:[aeio]|u(?!ni|s[eu]|r[ie]))/i', $word ) ? 'an' : 'a';
	}

	/**
	 * A label as it reads mid-sentence: plain capitalized words lowercased ("Lip Filler" is "lip
	 * filler"), brand names written their way ("Botox", "CoolSculpting"), anything else left alone
	 * ("IV", "A/C").
	 */
	private static function casing( $topic ) {
		$words = explode( ' ', $topic );
		foreach ( $words as $i => $word ) {
			$key = strtolower( $word );
			if ( isset( self::BRANDS[ $key ] ) ) {
				$words[ $i ] = self::BRANDS[ $key ];
			} elseif ( preg_match( '/^[A-Z][a-z]+(-[a-zA-Z]+)*$/', $word ) || preg_match( '/^[a-z]/', $word ) ) {
				$words[ $i ] = strtolower( $word );
			}
		}
		return implode( ' ', $words );
	}

	/** The automatic questions, when they were worked out and when they last changed (#622). Autoloaded: every page with open spots reads it. */
	const AUTO_OPTION = 'sitestaffr_panel_auto_questions';

	/** How long the automatic questions stand before they are worked out again, in seconds (12 hours). */
	const AUTO_TTL = 43200;

	/** Bumped when the wording rules change, so questions stored under the old rules are worked out again at once. */
	const WORDING = 2;

	/** Automatic questions kept in line, so hiding one or keeping one still leaves others to fill with. */
	const MAX_CANDIDATES = 6;

	/**
	 * What fills the open spots in Common questions (#622, round 1 mockup 9), in order: what visitors
	 * asked about most in the last 90 days (two conversations or more, worded as the middleware asked
	 * it where it has, #672), then, only after those, plain
	 * questions from the site (its hours, and pages a fixed rule words, such as a booking or pricing
	 * page; never "Tell me about <page title>", which visitors would see without the owner choosing
	 * it). Worked out again after 12 hours, when a conversation gets its topic, when a page card
	 * changes, or when hours are added or removed.
	 *
	 * @return array<int,array{question:string,count:int,source:string}> source is visitors or site.
	 */
	public static function candidates() {
		$has_hours = class_exists( 'SiteStaffr_Business_Hours' ) && 'configured' === SiteStaffr_Business_Hours::get_state();
		$stored    = get_option( self::AUTO_OPTION, array() );
		$stored    = is_array( $stored ) ? $stored : array();
		$have      = isset( $stored['questions'] ) && is_array( $stored['questions'] );
		if ( $have && isset( $stored['built'], $stored['hours'], $stored['wording'] ) && self::WORDING === (int) $stored['wording'] && (bool) $stored['hours'] === $has_hours && (int) $stored['built'] > time() - self::AUTO_TTL ) {
			return $stored['questions'];
		}
		global $wpdb;
		if ( ! isset( $wpdb ) || ! is_object( $wpdb ) ) {
			return $have ? $stored['questions'] : array();
		}
		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		$rows   = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT ai_topic AS topic, COUNT(*) AS n FROM %i
				 WHERE ai_topic IS NOT NULL AND ai_topic <> '' AND deleted_at IS NULL AND is_test_call = 0 AND created_at >= %s
				 GROUP BY ai_topic HAVING COUNT(*) >= %d ORDER BY n DESC, ai_topic ASC LIMIT %d",
				$wpdb->prefix . 'phoneease_calls',
				wp_date( 'Y-m-d H:i:s', time() - 90 * DAY_IN_SECONDS ),
				self::MIN_TOPIC_COUNT,
				30
			),
			ARRAY_A
		);
		$titles = $wpdb->get_results(
			$wpdb->prepare(
				'SELECT post_title, MIN(post_id) AS post_id, GROUP_CONCAT(chunk_text SEPARATOR " ") AS body FROM %i WHERE source = %s AND post_type <> %s GROUP BY post_title ORDER BY MAX(hit_count) DESC, post_title ASC LIMIT %d',
				SiteStaffr_Database::get_knowledge_table(),
				SiteStaffr_Knowledge_Manager::SOURCE_PAGE_CARD,
				'post',
				30
			),
			ARRAY_A
		);
		// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		$counts = array();
		foreach ( is_array( $rows ) ? $rows : array() as $row ) {
			$counts[ (string) $row['topic'] ] = (int) $row['n'];
		}
		$worded    = get_option( self::WORDED_OPTION, array() );
		$questions = self::line_up( self::from_topic_counts( $counts, self::MAX_CANDIDATES, is_array( $worded ) ? $worded : array() ), self::site_questions( self::pages_from_rows( $titles ), $has_hours ) );
		$sig       = md5( implode( "\n", array_column( $questions, 'question' ) ) );
		update_option(
			self::AUTO_OPTION,
			array(
				'questions' => $questions,
				'built'     => time(),
				'hours'     => $has_hours,
				'wording'   => self::WORDING,
				'sig'       => $sig,
				// "Last changed" on the owner's screen: when the line-up visitors can get last differed.
				'changed'   => ( isset( $stored['sig'], $stored['changed'] ) && $sig === $stored['sig'] ) ? (int) $stored['changed'] : time(),
			),
			true
		);
		return $questions;
	}

	/** When the automatic questions last changed (a Unix time), or 0 before they were first worked out. */
	public static function changed_at() {
		$stored = get_option( self::AUTO_OPTION, array() );
		return is_array( $stored ) && isset( $stored['changed'] ) ? (int) $stored['changed'] : 0;
	}

	/**
	 * Visitors' questions first, then the site's, without repeats (any case), up to MAX_CANDIDATES. Pure.
	 *
	 * @param array<int,array{question:string,count:int}> $visitors From from_topic_counts().
	 * @param string[]                                    $site     From site_questions().
	 * @return array<int,array{question:string,count:int,source:string}>
	 */
	public static function line_up( array $visitors, array $site ) {
		$out  = array();
		$seen = array();
		foreach ( $visitors as $v ) {
			$out[] = array(
				'question' => (string) $v['question'],
				'count'    => (int) $v['count'],
				'source'   => 'visitors',
			);
			$seen[] = self::key( $v['question'] );
		}
		foreach ( $site as $question ) {
			if ( ! in_array( self::key( $question ), $seen, true ) ) {
				$out[]  = array(
					'question' => (string) $question,
					'count'    => 0,
					'source'   => 'site',
				);
				$seen[] = self::key( $question );
			}
		}
		return array_slice( $out, 0, self::MAX_CANDIDATES );
	}

	/**
	 * The site's own plain questions: the hours question when hours are set, then pages a fixed rule
	 * words (booking, pricing, insurance, warranty, new clients, location). A page no rule knows is
	 * left out. Pure.
	 *
	 * @param string[] $titles    Page titles, most useful first.
	 * @param bool     $has_hours Whether the Business Profile has hours.
	 * @return string[]
	 */
	public static function site_questions( array $titles, $has_hours ) {
		$out = $has_hours ? array( 'What are your hours?' ) : array();
		foreach ( $titles as $entry ) {
			$page  = self::page( $entry );
			$title = $page['title'];
			if ( '' === $title || preg_match( self::SKIP, $title ) || self::serves( $page ) ) {
				continue;
			}
			foreach ( self::RULES as $pattern => $text ) {
				if ( preg_match( $pattern, $title ) && self::in_body( $pattern, $page ) ) {
					if ( ! in_array( $text, $out, true ) ) {
						$out[] = $text;
					}
					break;
				}
			}
		}
		return $out;
	}

	/**
	 * The automatic questions that show (#622): the owner's lines take their spots first, then the
	 * line-up fills what is left of three, skipping any the owner hid and any the owner already wrote
	 * (in any case, with or without the question mark). Pure; the visitor's panel and the owner's
	 * screen both use it (the screen's copy is SiteStaffrPanelOwner.fillQuestions).
	 *
	 * @param string[]                                              $own        The owner's lines.
	 * @param array<int,array{question:string,count:int,source:string}> $candidates From candidates().
	 * @param string[]                                              $hidden     Questions the owner hid.
	 * @return array<int,array{question:string,count:int,source:string}>
	 */
	public static function fill( array $own, array $candidates, array $hidden ) {
		$room  = 3 - count( $own );
		$out   = array();
		$taken = array_map( array( __CLASS__, 'key' ), array_merge( $own, $hidden ) );
		foreach ( $candidates as $c ) {
			if ( $room <= count( $out ) ) {
				break;
			}
			if ( ! is_array( $c ) || ! isset( $c['question'] ) || '' === trim( (string) $c['question'] ) ) {
				continue;
			}
			$key = self::key( $c['question'] );
			if ( in_array( $key, $taken, true ) ) {
				continue;
			}
			$taken[] = $key;
			$out[]   = $c;
		}
		return $out;
	}

	/** A question as compared for repeats: lowercase, single spaces, no closing punctuation. */
	public static function key( $question ) {
		return rtrim( strtolower( trim( preg_replace( '/\s+/', ' ', (string) $question ) ) ), " ?.!" );
	}

	/**
	 * What the 1.60-1.68 panel showed visitors: page-card titles, most-asked first. Only the 1.69
	 * migration reads it, so a site keeps the questions its visitors already saw (#598); open spots
	 * fill from candidates() (#622). Cached 12 hours; the page card builder clears the cache whenever
	 * a card is written or removed.
	 *
	 * @return string[]
	 */
	public static function suggest() {
		// "Hours exist" is baked into the list, so the cache is keyed by it: an owner who adds or
		// removes hours gets the other list immediately instead of after the 12 hours.
		$has_hours = class_exists( 'SiteStaffr_Business_Hours' ) && 'configured' === SiteStaffr_Business_Hours::get_state();
		$cached    = get_transient( self::cache_key( $has_hours ) );
		if ( is_array( $cached ) ) {
			return $cached;
		}
		global $wpdb;
		$table  = SiteStaffr_Database::get_knowledge_table();
		$titles = $wpdb->get_results( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$wpdb->prepare(
				'SELECT post_title, MIN(post_id) AS post_id, GROUP_CONCAT(chunk_text SEPARATOR " ") AS body FROM %i WHERE source = %s GROUP BY post_title ORDER BY MAX(hit_count) DESC, post_title ASC LIMIT %d',
				$table,
				SiteStaffr_Knowledge_Manager::SOURCE_PAGE_CARD,
				30
			),
			ARRAY_A
		);
		$questions = self::from_pages( self::pages_from_rows( $titles ), $has_hours );
		set_transient( self::cache_key( $has_hours ), $questions, 12 * HOUR_IN_SECONDS );
		return $questions;
	}

	/** Transient name for the list with or without the hours question. */
	public static function cache_key( $has_hours ) {
		return self::TRANSIENT . ( $has_hours ? '_hours' : '_nohours' );
	}

	/** Drop every cached list (a page card changed, or a conversation got its topic). */
	public static function forget() {
		delete_transient( self::cache_key( true ) );
		delete_transient( self::cache_key( false ) );
		// The automatic questions are worked out again on the next read; when they last changed is kept.
		$stored = get_option( self::AUTO_OPTION, null );
		if ( is_array( $stored ) ) {
			$stored['built'] = 0;
			update_option( self::AUTO_OPTION, $stored, true );
		}
	}

	/** strip_tags() outside WordPress, wp_strip_all_tags() inside it. */
	private static function strip_tags( $s ) {
		return function_exists( 'wp_strip_all_tags' ) ? wp_strip_all_tags( $s ) : strip_tags( $s );
	}
}
