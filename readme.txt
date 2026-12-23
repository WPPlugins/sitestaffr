=== SiteStaffr: AI Chatbot and Voice Receptionist for WordPress ===
Contributors: sitestaffr
Tags: ai receptionist, ai chatbot, voice assistant, lead capture, ai chat
Requires at least: 6.2
Tested up to: 7.2
Stable tag: 1.87.1
Requires PHP: 7.4
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

An AI chatbot and voice receptionist for your website. Answers 24/7 and captures the lead. Free plan: 50 conversations a month, no credit card.

== Description ==

SiteStaffr is an AI receptionist for your WordPress website. Visitors type or speak, and your agent answers 24/7 in 57+ languages from your own website pages. When a visitor leaves an email or phone, the lead lands in your inbox with a recap of the conversation. Start free: AI text chat for up to 50 AI conversations a month, no credit card.

https://www.youtube.com/watch?v=X6_9uRTu6GI

**Start free. Keep your AI chat free.** Every new site gets a 30 day free trial, no credit card required, with voice, the Blog Agent and AI Visibility included so you can try them on your own site. When the trial ends, your site moves to the Free plan on its own: AI text chat for up to 50 conversations a month, still with no credit card. Upgrade whenever you want voice, the Blog Agent and AI Visibility back.

Paid plans are $29, $69 and $129 a month. Every paid plan includes unlimited AI text chat with no per conversation fees, and only the voice minutes change between them.

No phone lines. No code. Set up in minutes.

**AI Text Chat**

* Unlimited AI text chat on every paid plan, with no per-conversation fees
* A chat widget on every page, for the visitors who would rather type than call
* Answers drawn straight from your own website content
* Takes down a visitor's name and their email or phone without sending them to a form

**Voice Agent**

* Visitors can talk to your agent without leaving your website
* No phone call to place, no number to set up, nothing for them to install
* 10 AI voices to match how your business sounds
* Contact details are captured mid-conversation, the same as in chat

**AI Knowledge Base**

* Sync your website pages so your agent answers from your own content
* Finds the right page even when a visitor asks in their own words
* Your agent learns your business, so there is nothing to script

**Built for Business**

* 57+ languages, so visitors get answers in the language they use
* Full conversation transcripts stored in WordPress
* An AI summary and suggested follow-up after every conversation
* Email alerts with one-click access to the transcript
* A usage dashboard showing conversations, leads, and voice minutes
* Change how the widget looks: colors, position, border styles, and icon

**Also Included on Paid Plans**

* Blog Agent writes SEO blog posts for your site, grounded in your business, ready for you to review before they publish
* AI Visibility checks whether ChatGPT, Perplexity, and Gemini mention your business when people ask about your field

**Two Widget Styles**

* Fixed-position widget with text chat and voice
* Inline button variant via `[sitestaffr_button]` shortcode

**Great For**

* Dental practices
* Medical practices
* Med spas and aesthetics
* Chiropractic and physical therapy
* Veterinary clinics
* Law firms
* Accounting and tax
* Insurance agencies
* Real estate
* Home services
* HVAC and plumbing
* Pest control
* Auto repair shops
* Salons and barbershops
* Fitness studios
* Any WordPress business that wants its website answering 24/7

== Installation ==

1. Upload the plugin files to `/wp-content/plugins/sitestaffr/`
2. Activate the plugin through the Plugins screen in WordPress
3. Go to `SiteStaffr` in wp-admin
4. Complete setup and connect your site
5. Add the widget shortcode to a page and test a conversation

== External Services ==

This plugin relies on SiteStaffr cloud services and third-party infrastructure providers to deliver chat, voice, AI, and billing features.

**SiteStaffr Cloud Service (Required)**
* Purpose: Site registration, authenticated chat and voice session orchestration, post-conversation processing, automatic daily indexing of new and updated pages so the AI can answer from them, and AI blog content generation (manual and scheduled Autopilot posts, including topic suggestions)
* Data sent: Site URL, installation identifier, the account email, whether your lead emails are on and go to the account email, your optional setup answer to "How did you find SiteStaffr?" (including any text you type for Something else), business context/settings, transcript text, and usage metadata required to deliver service features. For blog generation: the post topic/keyword, your business name and description, titles/URLs/short excerpts of your published pages and the internal link targets of your recent generated posts, drafts included (for internal linking and link variety), and your site's category/tag names. Generated posts are delivered directly back to your site and are not stored on SiteStaffr servers. For knowledge indexing: the text of published pages selected for indexing, sent when you run an update from Settings, during setup, and automatically once a day for pages that are new or have changed since they were last read. The stored text of those pages, and of facts you added, is also sent in small batches in the background to finish making it searchable. The daily pass reads pages only; it does not rewrite your saved business text unless you turn that on in Settings. Both automatic steps can be disabled entirely with the `sitestaffr_auto_index_enabled` filter. For practices that accept the Health data terms: the name, title, email and IP address of the person who accepts, and the name and email of anyone the terms are sent to for acceptance.
* Privacy Policy: https://sitestaffr.com/privacy
* Terms of Service: https://sitestaffr.com/terms

**OpenAI (Required via SiteStaffr service)**
* Purpose: Text chat replies, real-time voice conversation, AI-generated summaries, and AI blog content/image generation
* Data sent: Chat messages, voice audio during active sessions, transcript text, and prompt context needed to generate responses/summaries; for blog posts, the topic and business context needed to research and write the article
* Provider Policy: https://openai.com/policies/privacy-policy

**Stripe (Required for paid plans and add-ons)**
* Purpose: Subscription billing, checkout, and payment management
* Data sent: Billing identifiers, plan/add-on selection, and payment-related metadata
* Provider Policy: https://stripe.com/privacy

**Google Cloud (Required infrastructure)**
* Purpose: Hosting and secure operation of SiteStaffr cloud services
* Data sent: Service requests and operational metadata required to process authenticated plugin requests
* Provider Policy: https://cloud.google.com/privacy

**Data Handling**
* Transcripts and conversation metadata are stored in your WordPress database
* Configuration/auth metadata is stored for service operation
* Audio recordings are not persisted by this plugin

By using this plugin, you acknowledge relevant conversation and session data is transmitted to SiteStaffr cloud services to provide functionality.

== Privacy ==

SiteStaffr processes visitor conversation data to provide chat and voice agent functionality.

Data may include:
* Visitor contact details (if provided)
* Transcript text
* Session timing and usage metrics
* Business configuration you enter in settings

The chat widget sets one cookie, `sitestaffr_vid` (also kept in the browser's local storage): a random ID, with no personal details, used only to enforce the site owner's bans.

SiteStaffr does not use your data for advertising.

If Google's Site Kit plugin is connected on your site, the Blog Agent can plan topics from your own Search Console searches. SiteStaffr reads them through Site Kit on your WordPress and never connects to your Google account. The searches where Google shows your site past page 1 (the search phrase, the page it found, and its impressions and position) are kept in your WordPress database and sent to the SiteStaffr service with each topic request, where they are used to plan topics and not stored. You can turn this off under Blog Agent → Settings → Google search data.

== Frequently Asked Questions ==

= How does SiteStaffr work? =

Visitors click the widget on your site and start a text or voice conversation. SiteStaffr's AI uses your synced website content to answer their questions. After each conversation, you get a transcript, a summary, and suggested follow-up in your WordPress admin.

= How do I set it up? =

Install and activate, then follow the three step setup wizard: your business details, the free trial (30 days, no credit card), and your hours. SiteStaffr reads your pages and writes up your business for you. Watch the full setup in under three minutes: https://www.youtube.com/watch?v=X6_9uRTu6GI

= Is SiteStaffr free? =

Yes. Every new site starts with a 30 day free trial, no credit card required. After the trial, your site moves to the Free plan: AI text chat for up to 50 conversations a month, still with no credit card. Voice, the Blog Agent and AI Visibility are on paid plans from $29 a month.

= What happens when the trial ends? =

Your agent keeps answering by text. If you don't pick a paid plan, your site moves to the Free plan on its own. Your settings, what the AI has learned about your business and your conversation history all stay. You can upgrade at any time from Usage & Billing in the plugin.

= What counts as a conversation on the Free plan? =

Each new visitor chat counts as a conversation. The count starts again at the beginning of every month, and the Usage & Billing page in the plugin shows how many you have used.

= What do visitors see when the Free plan's monthly limit is reached? =

Your contact form. New visitors can still leave their name, their email or phone and a message, and it reaches you like any other lead. They never see an upgrade message. If that happens in a month, you get one email about it after the month ends, and upgrading turns the AI answers back on.

= Can my web designer or agency set it up for my clients for free? =

Yes. A partner can install SiteStaffr on a client's site and start them free: the 30 day trial, then the Free plan. When the client moves to a paid plan, partners earn 30% of what that client pays for the client's first 12 months. Details: https://sitestaffr.com/for/agencies/#partner

= Is this a chatbot or a voice agent? =

Both, in one widget. Most visitors type, so text chat is unlimited on every paid plan with no per-conversation fees. Anyone who would rather talk can do that on your site, using the voice minutes your plan includes.

= Will I be charged per conversation? =

No. Text chat is unlimited on every paid plan and is never billed per conversation. Voice is the part that varies by plan, and it is measured in voice minutes.

= Do I need a phone number or any other accounts? =

No. Visitors talk to your agent on your own website, so there is no call to place and no number to set up. You do not need your own OpenAI account either, because the AI is included in your plan.

= How does the AI know about my business? =

Setup reads your website, and after that SiteStaffr keeps up on its own: new and updated pages are read once a day, so the AI can answer questions about your services, pricing, hours, and more. You can trigger a read yourself from Settings, and review everything it has learned on the AI Knowledge page.

= What languages does it support? =

SiteStaffr supports 57+ languages for both text and voice conversations. Visitors can type or speak in their preferred language.

= Can I customize the widget appearance? =

Yes. You can change colors, position, border styles, icon, and choose between a fixed widget or an inline button. There are also 10 different AI voices to match your brand.

= Is audio recorded? =

No. Audio is not stored by this plugin. Conversation transcripts are saved in your WordPress database for your records.

= Does the widget show SiteStaffr branding? =

No. The widget does not display any SiteStaffr branding text.

= Is it a phone answering service? =

No. SiteStaffr works on your website. Visitors type or speak to it in the widget on your pages, so there is no phone line to forward and no number to set up. It answers their questions from your own website content and emails you their name and their email or phone when they leave them.

= What is an AI receptionist for a website? =

It is the person at the front desk, for your website: it greets visitors, answers their questions about your services, hours and pricing from your own pages, and takes down their details so you can follow up. SiteStaffr does this by chat and by voice, 24/7, including nights and weekends when nobody is in the office.

== Plans: Free, Free Trial and Paid ==

**Free trial.** 30 days, no credit card required. It includes voice, the Blog Agent and AI Visibility, so you can see the paid features working on your own site before you choose.

**Free.** AI text chat for up to 50 conversations a month, no credit card required. Your site moves to Free on its own when the trial ends, or when a paid plan ends. Free includes everything that runs on text chat: answers from your own pages, lead capture, chat buttons, guided forms, transcripts and lead emails. Voice, the Blog Agent and AI Visibility are on paid plans.

**Starter, $29 a month.** Unlimited AI text chat and 100 voice minutes, for smaller sites.

**Business, $69 a month.** Unlimited AI text chat and 300 voice minutes, for growing sites.

**Pro, $129 a month.** Unlimited AI text chat and 600 voice minutes, for busy sites.

Optional add ons can add more voice minutes to a paid plan.

The Free plan's monthly limit is counted and enforced by the SiteStaffr service, not by the plugin. When a Free site has used its 50 conversations a month, the widget shows your contact form instead of the AI until the next month starts. Visitors can still leave their details, and those still reach you. Visitors never see an upgrade message. The Free plan is covered by our Terms of Service: https://sitestaffr.com/terms

Visit [sitestaffr.com](https://sitestaffr.com/#pricing) for current pricing and plan details.

== Screenshots ==

1. The chat widget open on a live page, ready for a visitor to type.
2. Your dashboard opens with the leads captured this billing cycle, and who still needs a reply.
3. Every conversation in one list, with lead badges, channel and duration.
4. Usage and Billing shows your leads, how many conversations arrived while you were closed, and which pages start them.
5. Widget and Button settings, including style presets and your own brand color.
6. Settings, where your business profile tells your agent what you do.
7. One conversation in full: the recap, the captured lead, and the transcript.

== Changelog ==

= 1.87.1 - 2026-12-23 =

* Fix: the assistant's page list now holds only pages your visitors can open. Items only you see in WordPress, such as shop coupons, are no longer in it.
* Fix: the assistant no longer answers from a page you deleted, unpublished or protected with a password, and the Blog Agent no longer uses protected pages.
* Fix: on sites with more than one language (Polylang), visitors get links in their own language.
* New: automatic setup also learns pages whose text comes from your theme. If your site was set up before this update, open Knowledge and sync those pages once.
* Fix: a page you remove from Knowledge stays removed until you sync it again.
* Improvement: pages learned automatically are now found by meaning, not only by exact words.
* Fix: when a voice call cannot start, visitors see a plain message instead of a technical one.
* Change: when visitors only typed during your trial, the trial emails offer the Starter plan instead of Business, and say why.
* Fix: installs from the sitestaffr.com download no longer trigger "modified plugin file" warnings in security plugins such as Wordfence.
* Fix: the Meet your agent button on the last setup screen no longer runs into the note below it.

= 1.87.0 - 2026-12-09 =

* Setup now asks, optionally, how you found SiteStaffr.
* Fix: the chat no longer appears on your site until setup is finished and your site is connected.

= 1.86.4 - 2026-12-09 =

* Fix: the chat no longer appears on your site until setup is finished and your site is connected.

= 1.86.3 - 2026-12-09 =

* Setup now asks, optionally, how you found SiteStaffr.

= 1.86.2 - 2026-12-08 =

* Tested with WordPress 7.2.
* Trial-ending emails you switch off now stay off everywhere.
* Fix: a few admin boxes no longer show a colored stripe down one side.

= 1.86.1 - 2026-11-30 =

* Fix: the chat's common questions no longer come from pages about the industries or categories your business serves.

= 1.86.0 - 2026-11-28 =

* New: the chat window's headings can use your site's heading font, and the text can use your site's text font.
* New: Atrium can show an optional welcome picture across the top of its first screen.
* Change: the chat button's tooltip uses the chat window's font, and its default words now say "Ask by text or voice."

= 1.85.0 - 2026-11-25 =

* New: two chat window looks, Lobby and Atrium. Lobby gives your business a side in your color with your hours and phone, and a big greeting. Atrium is centered and calm: open now first, then Type, Talk or Phone.

= 1.84.1 - 2026-11-24 =

* Fix: a voice call's open and close sounds now play on Safari and iPhones.

= 1.84.0 - 2026-11-21 =

**Chat colors**

* New: Color can be a blend of two colors on the chat button and the chat window's header, Talk, Send and big buttons. Seven ready-made blends, or your own two colors, with a warning and a one-click fix when text would be hard to read.
* New: with no icon background, the chat button's icon takes the blend and keeps its outline.
* Fix: the chat button's filled icons showed as outlines on your pages.

= 1.83.0 - 2026-11-21 =

**Tone**

* New: one setting for how the AI agent sounds in the whole conversation, with a new Gentle and compassionate tone. The default hello follows it.
* Fix: editing the Settings page no longer resets the tone or erases the custom greeting.

= 1.82.0 - 2026-11-21 =

**Contact details**

* New: choose what your agent asks visitors for: name and phone, name, phone and email, name and email, or nothing. One sentence tells you what it will do.
* New: the same choice in the SiteStaffr App.
* New: when a visitor would rather not give a phone number or email, the lead says so.

= 1.81.0 - 2026-11-21 =

**Chat button**

* New: switch the chat button's background off to show only its icon, big and clear, with a soft halo that keeps it visible on light and dark pages.
* New: pick the icon from pictures. Only bold, filled icons are offered, so the button is easy to see.
* New: upload your own SVG icon. It is cleaned and filled in your icon color.

= 1.80.1 - 2026-11-21 =

**Chat window and forms**

* Fix: the 18 new languages were checked a second time, line by line, and about 120 phrases now read more naturally.
* Fix: Japanese and Chinese lists and sentences use their own punctuation, Arabic and Persian lists their own comma, and French keeps its space before a question mark.
* Fix: German keeps its capital letters, and Turkish its dotted and dotless i, where a field name or question sits inside a sentence.

= 1.80.0 - 2026-11-21 =

**Chat window and forms**

* New: the chat window and forms speak 20 languages. Visitors on a page in German, Japanese, French, Russian, Portuguese, Italian, Dutch, Polish, Turkish, Chinese, Persian, Vietnamese, Indonesian, Korean, Czech, Arabic, Ukrainian or Hungarian see SiteStaffr's words in that language, as Spanish pages already did.
* New: Arabic and Persian pages show the chat window and forms right to left.
* New: on the Chat Window and Form tabs, type your own words for each language your site has pages in.

= 1.79.6 - 2026-11-21 =

**Dashboard**

* New: skip the Getting started checklist with "Skip these steps". "Show setup steps" under Try your agent brings it back.
* Change: the checklist lists only your own two steps and gives way to your weekly report as soon as both are done.

= 1.79.5 - 2026-11-21 =

**Chat window**

* Fix: the plain look for AI replies shows a short line above each reply instead of a line down its left side.

= 1.79.4 - 2026-11-20 =

**Conversations and forms**

* Fix: the Ban visitor question now says what a ban covers: their device for good, their internet address for 24 hours, and the phone and email they gave.
* Fix: the Spam protection note no longer promises that every form still sends when the check cannot run.

= 1.79.3 - 2026-11-20 =

**Setup**

* Fix: setup's error box and the "voice minutes are used up" notice have a full border instead of a colored stripe down the side.
* Fix: the "voice minutes are used up" notice no longer shows on setup.

= 1.79.2 - 2026-11-20 =

**Updates**

* Fix: after an update, the plugin keeps telling SiteStaffr its new version until SiteStaffr confirms it, retrying within minutes.

= 1.79.1 - 2026-11-20 =

**Setup**

* Fix: when your host's bot protection blocks SiteStaffr, setup step 1 says so (instead of asking you to make a public site public), shows what to let through, and gives the support email for help.

= 1.79.0 - 2026-11-20 =

**AI Assistant**

* New: on a Spanish page, the chat window, forms and the call screen speak Spanish. The Form and Chat Window tabs take Spanish wording for your questions, greeting and buttons. English and Spanish only; other page languages are unchanged.
* Change: Ban visitor bans the visitor's device for good, their internet address for 24 hours (phone carriers and offices share addresses), and the phone number and email the conversation captured. The banned list shows when each ban ends.
* Fix: a voice conversation is billed even when the visitor hangs up and closes the tab within a few seconds.
* Fix: a voice conversation is no longer cut off when a visitor starts to leave the page and then stays.
* Security: only the visitor's own browser can reconnect a voice conversation that dropped.
* Fix: on sites whose theme draws a page from its own template, the AI learns what visitors actually read on that page. Re-sync affected pages for the change to reach the AI.
* Fix: a page form keeps the lead, marked Not verified, when Google reCAPTCHA cannot run on keys that have never worked on the site, and the Spam protection card warns that the site key is likely wrong.
* Fix: a site behind a single proxy no longer turns every form visitor away for good after its reCAPTCHA secret key is changed.

**SiteStaffr App**

* New: sign in with your phone's lock (a passkey) after an emailed code, and remove a phone or computer for real from Account.
* New: medical practices can accept the health data terms in setup or the App. Their lead emails carry no visitor details and the AI never asks for medical details.
* Change: a form lead shows each question over its answer, and the contact card has full-width call and email buttons.
* Change: conversation buttons in lead emails open the conversation inside the App, behind its sign-in.
* Change: the suggested follow-up in a recap sits in a light tinted box.

**Accounts & Billing**

* Fix: a free (complimentary) site that reaches a plan button hears that it already has a plan, instead of a connection error.
* Fix: sites with a past-due payment follow the new grace rules: text chat stays on, and voice reconnects behave correctly.

= 1.77.4 - 2026-11-19 =

* Change: Setup's plan step now shows the plan a site already has, says when a trial is running, and explains a refused checkout on the page.

= 1.77.3 - 2026-11-19 =

**AI Assistant**

* Fix: a backslash a visitor types in a form answer now shows in the recap email and on the Leads page instead of disappearing.
* Fix: with the new chat window on, the Fixed Widget tab no longer shows button color fields that had no effect. A note says where the button's color is set, and the preview now matches the button on your site.
* Fix: tooltip text on an Outline button's glow color is easier to read in older browsers.

**SiteStaffr App**

* Change: the conversation link in the leads spreadsheet export now opens the conversation in the SiteStaffr App, so only your team can open it.

**Behind the scenes**

* Admin screens are ready for the jQuery version coming in WordPress 7.3.

= 1.77.1 - 2026-11-18 =

**AI Assistant**

* Fix: on a voice call, an email the caller spells out is now saved exactly as they confirmed it. When the call's transcript ran "dot" into the spelled letters, the saved address could differ from the one read back. The assistant now reads back the address that was actually saved, so the caller confirms what is stored.

= 1.77.0 - 2026-11-17 =

**AI Assistant**

* Security: a saved conversation can now only be updated by the visitor's own browser, so someone who learned a chat's id can no longer change its transcript or the lead's contact details.
* Fix: a button placed on a page now shows the colors chosen for it on themes that color every button themselves, such as Twenty Twenty-One. It showed the theme's dark color whatever style was picked.
* Fix: on a phone, Settings → Custom Hours now puts each day's opening and closing times on their own line, so the closing time is no longer cut off.

= 1.76.0 - 2026-11-16 =

**Updates**

* Security: the plugin now checks its own releases against new signing keys.

= 1.75.0 - 2026-11-13 =

**Forms on a page**

* New: the Spam protection card counts visitors whose browser could not load the spam check, so you can see when a form is not reaching people.
* New: the card warns you when your spam check has turned away 10 or more visitors and let none through since you saved your keys, which usually means a wrong key.
* New: after changing your spam check, "My pages are refreshed" ends the 48 hour changeover early.
* New: a lead that came in without passing the spam check is held back from Salesforce until you send it yourself from the conversation.
* Fix: pressing Send twice, or a browser that retries, now makes one lead instead of two.
* Fix: the limits on how many forms one visitor or one site can send hold when many arrive at the same moment.
* Fix: a form is refused when it is sent from another website, or when the form was only ever set up for the chat.
* Fix: a spam check answer is accepted only when it was made for your site and for this form.
* Fix: saving the Spam protection card clears your page cache only when something visitors see has changed.

= 1.74.2 - 2026-11-12 =

**Salesforce**

* Fix: a lead Salesforce could not take because of a passing problem is now sent again on its own, a few times over the next day. The conversation says "Salesforce: will retry" only while that is still going to happen, and "Salesforce: not sent yet" otherwise, with the Retry link.
* New: when Salesforce refuses a lead, the conversation says why, for example "Salesforce refused this lead: a field your Salesforce requires on leads was empty." The Conversations list marks the lead "Not in Salesforce".

= 1.74.1 - 2026-11-11 =

**Conversations**

* New: a chat where the visitor switches between typing and talking is now one conversation. You see one transcript with a line at each switch ("Switched to voice chat", "Switched to text chat"), one recap for the whole chat, one row in your list, and one lead and one email.
* Note: chats saved before this update stay as they were.

= 1.74.0 - 2026-11-11 =

**SiteStaffr App**

* New: the Agent tab. Change your agent's hours, see the questions it couldn't answer this week and answer one or mark it not needed, add or edit what it knows and how it should act, and have it read your website again after you change a page.
* New: the Emails screen. See who gets your notification emails and change it from your phone: turn each email on or off, choose every conversation or qualified leads only, send a test, and add or remove people who are copied in. The "Email settings" link in SiteStaffr's emails now opens it.
* New: reset your app link. If a link was forwarded or a phone was lost, tap Reset the App link (App, Account) or Reset link (SiteStaffr, Settings, Email Notifications). Every old app link and every conversation link in old lead emails stops working, and every other phone needs a code again. The new link is emailed only to you; your team gets it only if you tap "Send the new link to your team".
* Security: a reset also ends the blog review link shown in the App, so a lost phone can no longer publish a waiting draft. The review link in the Blog Agent's email keeps working.
* Fix: a fact whose title is over 255 characters now says so, instead of "Failed to save".

= 1.73.3 - 2026-11-10 =

**SiteStaffr App**

* New: reset your app link. If a link was forwarded or a phone was lost, tap Reset the App link (App → Account) or Reset link (SiteStaffr → Settings → Email Notifications). Every old app link and every conversation link in old lead emails stops working, and every other phone needs a code again. Blog Agent review links keep working.
* New: the new link is emailed only to you. Your team gets it only if you tap "Send the new link to your team".
* New: opening an old link now says "This link was reset" and offers to email the newest one to your team.

= 1.73.2 - 2026-11-10 =

**SiteStaffr App**

* New: the Emails screen. From the Agent tab, see who gets your notification emails and change it from your phone: turn each email on or off, pick whether lead emails come for every conversation or qualified leads only, send an email to its own address, and add or remove people who are copied in.
* New: adding someone asks for a fresh code first, even on a phone that is already unlocked, unless you unlocked it in the last five minutes. Removing someone or switching an email off never does, and nobody gets an email about the change.
* New: the "Email settings" link at the bottom of SiteStaffr's emails to you now opens this screen.

= 1.73.1 - 2026-11-10 =

* New: the SiteStaffr App's Agent tab. Change your agent's hours, see the questions it couldn't answer this week and answer one or mark it not needed, add or edit what it knows and how it should act, and have it read your website again after you change a page. Every change needs your sign-in on that phone; the link alone still shows only a locked page.
* Fix: a fact whose title is over 255 characters now says so, instead of "Failed to save".

= 1.73.0 - 2026-11-09 =

**SiteStaffr App**

* New: the SiteStaffr App now has four tabs, Home, Leads, Agent and Account, and opens on Home. Home shows whether your agent is answering, the next person to reach, the last seven days, and what needs you.
* New: the Leads tab adds All conversations, every chat and voice conversation grouped by day, with Waiting and Followed up marks. Open any conversation right in the App, and search by name or by what people asked.
* New: the Account tab shows your plan, your voice minutes and when they come back, in plain words. Its buttons open your account page on sitestaffr.com, and it lists the phones and computers that can open the App, so you can remove one.

**AI Assistant**

* Fix: on a site whose WordPress time zone was never set, the chat window no longer says "Closed" during business hours. Your hours still show, and SiteStaffr asks you to set your time zone, with a one-click button for your own.

**Accounts & Billing**

* Fix: the Leads page and its CSV now count each lead in the same billing cycle as Usage & Billing, so a lead written just after midnight on the 1st lands in the right month.

= 1.72.7 - 2026-11-09 =

* New: the SiteStaffr App's Account tab shows your plan, your voice minutes and when they come back, in plain words for every plan state. Its buttons open your account page on sitestaffr.com. It also lists the phones and computers that can open the App, so you can remove one or stop the App on the one in your hand, and it shows who can sign in.

= 1.72.6 - 2026-11-09 =

* New: the SiteStaffr App's Leads tab now reads Waiting, Everyone and All conversations. All conversations lists every chat and voice conversation, one card per day, with Waiting and Followed up marks, and lets you search names or what people asked. This week now opens from Home's "See the week", and older This week links still open it.

= 1.72.5 - 2026-11-09 =

* Fix: the Leads page and its CSV now count a lead written just after midnight on the 1st in the same billing cycle as Usage & Billing does, on sites whose time zone is not UTC.

= 1.72.4 - 2026-11-09 =

* New: the SiteStaffr App opens on Home, with four tabs: Home, Leads, Agent and Account. Home shows whether your agent is answering, the next person to reach, the last seven days, and what needs you. Leads keeps Waiting, Everyone and This week. Older links still open where they did.

= 1.72.3 - 2026-11-05 =

* Fix: on a voice call, a name the visitor gives in a questioning tone ("Mario?") is now saved, so the AI no longer asks for it again before saying goodbye.

= 1.72.2 - 2026-11-05 =

* Fix: when a visitor asks for a callback and gives a phone number or email but no name, that contact now shows on the conversation page and in your follow-up lists.
* Fix: contact details picked up from the transcript after a call are now saved on the conversation too.
* Fix: on a voice call, the AI asks for the visitor's name before saying goodbye when it only has a phone number or email.
* Fix: on a voice call, when the visitor corrects only the end of their phone number or its area code, the AI fixes the number and reads it back instead of asking for the whole number again.
* Fix: a business name that ends in a period no longer gets a second period in the chat greeting.
* New: the AI can tell visitors whether you are open right now and when you next open, using your business hours and your site's time zone (Settings > General).

= 1.72.1 - 2026-11-04 =

* Fix: with the Concierge chat style, your logo beside the business name now fits inside its circle.
* Fix: the Color, logo and font window keeps the chat preview in view beside it.
* Fix: when your chat style shapes the chat button (Concierge, Front Desk, Workshop, Talk Now), the Fixed Widget preview now shows that button, and a note says the style sets it.

= 1.72.0 - 2026-11-04 =

**Forms on your pages**

* New: put any of your forms on a page with a shortcode or the SiteStaffr Form block. Answers arrive as leads, like a chat. No AI runs on the page, and it never uses your minutes.
* New: Spam protection in Settings. Every form already has a hidden trap field, a minimum fill time and send limits, and you can add Cloudflare Turnstile or Google reCAPTCHA v3.
* New: a rush of form sends never loses a lead. Above 60 leads an hour a lead is still saved and shows in Leads, but its email and Salesforce push are skipped, and Spam protection tells you.
* New: change how a form looks on a page. Pick a starting style (Simple, Refined, Soft or Compact), light or dark, your own colors, and fine-tune the fields, labels, button, corners and spacing, with a live preview. Send its leads to their own email address.
* New: Long answer and Checkbox question types.
* In Chrome and Edge, a form's dropdown opens a styled list that follows the form's spacing, corners and colors.
* Spam protection: Check keys now tests Google reCAPTCHA for real, with a live check from your Settings page, and a mistyped secret key no longer turns visitors away. Their leads are kept and marked Not verified.

= 1.71.2 - 2026-11-02 =

**Trial, plans and billing**

* Fixed: the "your voice minutes may run out" email no longer goes out by mistake right after your minutes renew, when one long call made the pace look too fast.
* Fixed: on a yearly plan, the date your voice minutes refill shows your plan's own day, not the evening before.
* Fixed: the "Move up a plan" button on Usage & Billing no longer appears when your billing details are not complete yet.

= 1.71.1 - 2026-11-01 =

**Your AI assistant**

* Fixed: a visitor who reaches the daily message limit in the evening can chat again the next morning, instead of staying blocked for most of the next day.

**Trial, plans and billing**

* Fixed: during the free trial, the Usage & Billing note that your trial days come off your first bill no longer disappears in the evening.
* Fixed: the trial countdown at the top of SiteStaffr screens always agrees with Usage & Billing, and says "Trial ends today" on the last day.

= 1.71.0 - 2026-10-31 =

**Your AI assistant**

* New: three more chat window looks, Poster, Blueprint and Sketch, for eight in all, and on computers the chat can open as a full-height side panel with any look.
* Improved: the chat window's often-asked questions are worded the way your visitors ask them, whatever your business does, and never read "Can you tell me about off-topic?".
* Fixed: on voice conversations, more everyday Spanish sentences are recognized, so the assistant keeps replying in Spanish.

**Leads, conversations and reports**

* New: the leads app has a This week tab with the week's conversations, leads and what people asked about.
* Changed: in Conversations, people who left their details stand out, each conversation's details sit in chips above the transcript, and its actions are a slim strip of icons beside it. Copy the recap or contact info in one click.
* Changed: every PDF you print from SiteStaffr shares one design, with your logo at the top and your business name and page numbers at the foot.
* Fixed: the main teal buttons are a darker teal so their white text is easy to read.

**Trial, plans and billing**

* New: during the free trial, Usage & Billing says that choosing a plan now takes the trial days left off your first bill, and the Monday summary email shows the trial days and voice minutes left.
* Improved: the emails before your trial ends point you to the plan that fits how much your agent has talked with visitors.
* Fixed: on Usage & Billing, conversations just after midnight on the 1st count in the right month, and on a yearly plan voice minutes used and left add up.

= 1.70.18 - 2026-10-30 =

* Improved: the chat window's often-asked questions are now worded the way your visitors actually ask them, whatever your business does.

= 1.70.17 - 2026-10-30 =

* Fixed: the chat window's often-asked questions no longer show "Can you tell me about off-topic?" when visitors asked about things the business does not do.

= 1.70.16 - 2026-10-30 =

* Improved: the emails before your free trial ends now point you to the plan that fits how much your agent has talked with visitors.

= 1.70.15 - 2026-10-30 =

* New: during the free trial, Usage & Billing says that choosing a plan now takes the trial days left off your first bill.

= 1.70.14 - 2026-10-30 =

* New: during the free trial, the Monday weekly summary email ends with how many trial days and trial voice minutes are left.

= 1.70.13 - 2026-10-30 =

* Fixed: on Usage & Billing, conversations just after midnight on the 1st now count in the right month, and days follow the same Eastern time the rest of the page uses. On a yearly plan, voice minutes used and left now cover the same month, so they add up.

= 1.70.12 - 2026-10-30 =

* New: the leads app has a This week tab with the week's conversations, leads and what people asked about.

= 1.70.11 - 2026-10-29 =

* Fixed: the main teal buttons are a darker teal so their white text is easy to read.

= 1.70.10 - 2026-10-29 =

* Fixed: on voice conversations, more everyday Spanish sentences (about family, accidents, insurance or a lawyer) are now recognized, so the assistant keeps replying in Spanish after a stray English word.

= 1.70.9 - 2026-10-29 =

* Fixed: in the printed Usage report, "Where conversations started" is now a table like Top pages, with the most leads first, so long button names no longer break mid-word. The "Voice minutes a day" chart no longer prints a cut-off number over its highest day.

= 1.70.8 - 2026-10-29 =

* Changed: every PDF you print from SiteStaffr (the Dashboard report, the Usage report, a conversation and the leads list) now shares one design: your logo at the top, a teal rule, boxed sections, and your business name with "Page 1 of 2" at the foot of every page. Your browser's date line and the private link no longer print. A printed conversation starts on page 1, and the printed leads list includes each person's phone and email. The two "Monthly report"s are now called "Dashboard report" and "Usage report".

= 1.70.7 - 2026-10-28 =

* Changed: on a conversation, the actions (copy, print, share, email, mark as unread, report, ban, trash) are now a slim strip of icons beside the transcript that stays in view; each icon shows its name on hover. On a phone they are a bar along the bottom of the screen, with More for the rarer ones.

= 1.70.6 - 2026-10-28 =

* Changed: on a conversation, the client info copy button now says "Copy contact info", the "Every conversation" link turns dark teal on hover, and the Mark followed up check is larger.

= 1.70.5 - 2026-10-28 =

* Changed: the Sketch chat window look no longer draws an arrow beside the greeting.

= 1.70.4 - 2026-10-28 =

* New: three more chat window looks, Poster, Blueprint and Sketch, for eight in all.
* New: on computers the chat can open as a full-height side panel instead of a floating window, with any look.

= 1.70.3 - 2026-10-28 =

* Changed: in Conversations, people who left a phone or email stand out as light teal cards. A conversation's details sit in small chips above the transcript, with the page it started on one click away, and Newer and Older are buttons.

= 1.70.2 - 2026-10-28 =

* Changed: a conversation's transcript names your agent by your business name. Copy the recap, or the visitor's name, phone and email, with one click from the top of each card.
* Fixed: "Their N other conversations" now opens a list of everything that person said, instead of reopening one conversation.

= 1.70.1 - 2026-10-28 =

* New: open spots in your chat window's common questions fill themselves with what visitors ask most. Your own questions always come first, and Keep turns one of theirs into yours.
= 1.70.0 - 2026-10-28 =

* Added: ban a visitor's device, not only their IP, so a ban holds when a mobile carrier changes the address. When the AI ends a chat for abusive messages, that device is locked out for 24 hours automatically.
* Changed: the AI answers abusive messages with a calm redirect, then a warning, and ends the chat on the third.
* Changed: the Quick Sheet look is offered again on every site.

= 1.69.10 - 2026-10-28 =

* Changed: question ideas in the Chat Window tab now come from what your visitors ask about most, never from blog posts.
* Fixed: the opening hours in the chat window no longer break in the middle of a time, and the preview keeps all your common questions in view.

= 1.69.9 - 2026-10-27 =

* Fixed: when a visitor talking to the AI says a phone number or email it read back is wrong, the AI asks for it again and saves what they say, instead of treating the "no" as a yes. Takes effect with the new voice model in January.

= 1.69.8 - 2026-10-27 =

* Added: any color for each part of the chat window, with text that stays readable; a hard-to-read text color is refused.
* Added: corners in any size, your theme's fonts, and your own greeting and Talk and Type words. Show or hide the hours and phone number.

= 1.69.7 - 2026-10-27 =

* Changed: on the Chat Window tab, click a part of the preview to change just that part. Fine-tune is sorted by where each setting shows.
* Added: your logo or initial beside the assistant's replies.

= 1.69.6 - 2026-10-27 =

* Fixed: the usage report prints in full from Chrome's normal print settings, on Letter or A4. Before, page margins switched it to the phone layout and cut off Voice and text, After hours and Leads by week.
* Changed: on the usage report, Top pages and Week by week each run the full width, one above the other.
* Fixed: on the printed report's daily charts, "Today" no longer runs into the month's last day.

= 1.69.5 - 2026-10-27 =

* Changed: the Chat Window preview outlines what you just changed for two seconds, on the screen where it shows.

= 1.69.4 - 2026-10-27 =

* Fixed: the Chat Window preview changes once per click, and moves to where the change shows: the first screen for Opens on, common questions, opening hours and a look that opens differently (Talk Now opens on voice), and the phone for On phones.
* Fixed: a site that never wrote its own common questions keeps the ones its chat window already shows, now as its own.

= 1.69.3 - 2026-10-27 =

* Fixed: "Answering visitors" at the top of every SiteStaffr page is plain status again and no longer reloads the Dashboard. Warnings still link to where you fix them.
* Fixed: the printed and shared usage report matches the new Usage & Billing page: Top pages by short name, Week by week, and where conversations started.

= 1.69.2 - 2026-10-27 =

* Changed: the Chat Window tab's "Color, logo and font" opens a window for your logo, color and font. Publishing also updates Settings → Brand.
* Changed: a look sets the chat window's style, with one way back to it; switching looks asks before replacing your changes.
* Changed: common questions start empty on new sites. Add up to three, or pick ideas from your pages.
* Added: leaving with unpublished chat window changes asks first, and the Chat Window tab shows a dot.
* Removed: the Main action setting, which showed the same Call us button for every choice.

= 1.69.1 - 2026-10-27 =

* Changed: Usage & Billing highlights are four short stats you can read at a glance: contact details left, after hours, the page that brought the most leads, and the busiest day. Pages go by their own short name, like "Pricing" instead of the full title with your site name.

= 1.69.0 - 2026-10-27 =

* Changed: Usage & Billing on a yearly plan or a complimentary account shows one calendar month at a time instead of the whole year. Voice minutes still reset every month on the plan's own date.
* New: Usage & Billing has a Move to the next plan up button on the plan card. It opens a window with both plans side by side, the voice minutes you gain and what you pay today.
* New: hover, tap or tab to any chart, ring or donut on Usage & Billing to see that day's or week's numbers.
* New: Usage & Billing shows where conversations started, by chat widget and by each button. Per-button counts start with this version.
* Changed: Leads by week names each bar by its first day, and counts by month when the period is longer than five weeks. Week by week replaces the day-by-day table, and Top pages link to the page in a new tab. Print or share is now an icon.

= 1.68.9 - 2026-10-27 =

* Changed: the Chat Window tab's preview shows your chat window alone and whole, with no scrollbars.

= 1.68.8 - 2026-10-27 =

* Fixed: the Chat Window tab's preview now shows your chat on home pages that also have a SiteStaffr button. Before, it showed only the launcher.

= 1.68.7 - 2026-10-26 =

* Changed: the Chat Window tab shows each look as a small picture of your chat in your colors, with every other setting folded into Fine-tune. Changes show in the preview first and reach your site only when you press Publish; Discard puts back what visitors see.

= 1.68.6 - 2026-10-26 =

* Changed: while a visitor talks to the AI, the chat window says "Talking" instead of "On a call", and the launcher and placed buttons say "Click to end" instead of "hang up".

= 1.68.5 - 2026-10-26 =

* Fixed: on a phone, the half-height chat window no longer cuts off its Talk and Ask screens; whole pieces drop out when they do not fit.

= 1.68.4 - 2026-10-26 =

* Changed: the leads app wears your brand (logo and color, SiteStaffr's look when none is set) and has a new Everyone tab with search, filters, CSV and Print. Nothing in it asks for a WordPress sign-in.

= 1.68.3 - 2026-10-26 =

* Fixed: the chat window no longer shows a scrollbar on its first screen, and long common questions wrap to two lines instead of spilling out of their box.

= 1.68.2 - 2026-10-26 =

* Fixed: on the Chat Window tab, choosing a starting look now changes the preview right beside it, and the preview shows the text chat.

= 1.68.0 - 2026-10-26 =

* New: Usage & Billing is redesigned as an easy-to-read report, with key numbers compared with last month, charts for voice minutes and conversations, leads by week and your top pages.
* New: the printable monthly report is now a two-page summary with charts you can share.
* Fixed: if a card payment fails, your agent keeps answering visitors through the payment grace period instead of stopping right away.
* Fixed: a new site's billing sign-up retries within seconds when asked to try again, instead of waiting hours.
* Fixed: removing an agency that is also your billing email now says it keeps billing access until you change the billing email.

= 1.67.0 - 2026-10-26 =

* New: agency codes. If a web agency manages your site, paste its code in setup or in Settings, Account & Connection, and the agency can look after your plan, card and invoices. The code never charges anyone, and you can remove the agency's access at any time.
* Fixed: Blog Agent settings changes no longer undo themselves a minute later.
* Fixed: a new blog post now links early to the page it was planned to support.
* Fixed: the Greeting Tone names now match how your agent sounds, and the "Saved" note is easier to read.
* Fixed: the daily limit on writing your Agent Summary with AI now applies, and says to try again tomorrow when reached.

= 1.66.4 - 2026-10-24 =

* Fixed: setup now stops with a clear message when your site could not connect, instead of finishing as if it were live.
* Fixed: at the daily limit for website scans, setup shows the box to write your summary by hand.
* Fixed: the Knowledge tab now points to Settings for business hours, and the Qualified leads wording says a name is needed with a phone or email.

= 1.66.3 - 2026-10-23 =

* Fixed: on a phone, the chat bubble no longer covers the Edit first button on the page where you review a new blog post.

= 1.66.2 - 2026-10-23 =

* Fixed: an unusual email address typed by a visitor can no longer add a hidden copy to your reply when you tap their email on the leads page, in a conversation or in the new-lead email.

= 1.66.1 - 2026-10-23 =

* Fixed: an owner who canceled no longer gets a "your voice minutes run out before they reset" heads-up; the plan ends at the period end, so that warning was wrong.
* Fixed: the trial heads-up only says the site moves to the Free plan when it really will.
* Fixed: a crash while the weekly summary was being put together no longer loses that week's summary.

= 1.66.0 - 2026-10-23 =

* Improved: the Blog Agent review page is built for a phone. Publish stays at the bottom of the screen, the page says nothing goes live until you press it, and it shows how the post can look in Google.
* Improved: the shared conversation page shows the person, their phone and email and what they asked first, then the conversation, and says when the link stops working.

= 1.65.0 - 2026-10-23 =

* New: a weekly summary email (Mondays, 8 AM) with conversations, leads, who is still waiting and what your agent couldn't answer. On by default, skipped in a quiet week, counts only on the Free plan.
* New: a heads-up email before a trial ends (7 days and 1 day) and before voice minutes run out. Switch it off with "Warn me before it happens" in Settings.

= 1.64.0 - 2026-10-23 =

* New: when the assistant can't answer, visitors see plain words and a way forward (send again, leave their details, or talk instead where voice works), in the chat window's own style.
* New: if the assistant can't answer at all, the chat opens on a screen that takes a message, with your phone and hours.
* Fixed: "Keep my plan" now explains when your plan has already renewed, instead of showing a generic error.
* Fixed: trial notes use your real trial dates, and trial and Free plan emails can no longer arrive twice.

= 1.63.1 - 2026-10-23 =

* Fixed: a chat saved twice at the same moment is stored once, so you get one lead email for it.
* Fixed: the "voice minutes used up" email can no longer arrive twice.

= 1.63.0 - 2026-10-22 =

* New: a redesigned chat window with five looks (Front Desk, Concierge, Workshop, Quick Sheet and Talk Now). Visitors can talk or type from the first screen, and switching between them keeps the conversation.
* New: Match my site reads your theme's colors, font and corners, and the Chat Window screen lets you adjust everything with a live preview on your own home page.
* New: your visitor's details appear only as they are saved, with one card to check them when the assistant asks. Long spoken answers show in full, with waves while the assistant speaks.
* New: when a trial ends, you get one calm note that your agent still answers by text.
* Improved: emails about your site now come from SiteStaffr in a cleaner layout and carry your own brand color, logo and name.
* Improved: a voice chat left on mute checks in after 30 seconds and ends after a minute, offering to keep going by typing.
* Fixed: a slow server can no longer hold up saving a text chat.
* Fixed: the Dashboard and Usage & Billing agree on whether your voice minutes will last.
* Existing sites keep their current chat window until the owner saves the new controls.

= 1.62.0 - 2026-10-21 =

* New: a clearer Usage & Billing page. Your plan, voice minutes left and what your assistant brought in come first, with one chart that shows whether your minutes will last and what used them.
* New: when voice minutes are running short, Usage & Billing offers the right number of extra minutes to keep voice answering.
* New: the page your lead email opens shows the people waiting one at a time, with call and email buttons and Mark followed up. You can add it to your phone's home screen.
* New: Conversations has three simple filters (All, Waiting, Followed up), a search that finds names, phone numbers and emails, and a cleaner conversation page.
* New: mark a question on the coaching list as "Not needed" and it stays off the list.
* Improved: you can now write more custom instructions for your agent (2 on Starter, 5 on Business, 10 on Pro and during the free trial), and each one can be up to 500 characters.
* Improved: Usage & Billing shows the price you actually pay.
* Fixed: the coaching list no longer flags questions your assistant already answered, such as your business name or website.
* Fixed: the setup wizard fills in your Business Name, and hand-added facts no longer count as a Knowledge page.
* Fixed: moving up a plan shows a single renewal date.

= 1.61.0 - 2026-10-20 =

* New: the Dashboard report card shows the topics visitors asked about and the questions your assistant could not answer, with a button to add an answer.
* New: print or save the Dashboard report as a one-page PDF in your business's name.
* New: a Waiting list with phone and email links and Mark followed up on each row.
* New: a header at the top of every SiteStaffr page with your status and the number of people waiting.
* New: a Your agent column on the Dashboard with a voice minutes circle.
* Improved: text chats now count in your usage records.
* Fixed: voice sessions can no longer be billed to your minutes by anyone but your own site.
* Fixed: Knowledge sync no longer fails on Elementor pages.
* Fixed: older leads no longer drop off the Dashboard follow-ups.

= 1.60.0 - 2026-10-16 =

* New: a clearer Dashboard. Call-back slips lead with the phone number, Followed up can be undone, Activity shows a full history with names, and Agent Health lists problems first.
* New: during a voice call, the button shows whether the assistant is listening, thinking or speaking.
* New: a 2:34 setup video on this page, plus a "How do I set it up?" FAQ.
* Fix: Spanish-speaking callers can leave a phone number and email by voice, including numbers said in groups.
* Fix: a spelled-out email is saved whole, and a caller repeating their saved number is simply confirmed.
* Fix: the voice assistant no longer switches language when a caller says one stray word.
* Fix: in long voice calls the assistant remembers what was said earlier, and it always gets a way to reach the caller.
* Fix: a form filled in by text chat now shows its finish message.
* Fix: four button icons showed as a microphone on the page.
* Fix: the Neon style's tooltip is readable on bright colors.
* Security: removed an old voice connection route the widget no longer used.

= 1.59.4 - 2026-10-13 =

* New: after your first lead, the SiteStaffr Dashboard asks once if you'd review us on WordPress.org.
* Fix: Reset to Fresh Install keeps a staging site connected to staging.
* Fix: voice forms ask the visitor to check their details before finishing.
* Fix: business names are saved with capital letters.
* Fix: a note for your team now appears in the lead email and recap.
* Fix: text chat after a finished voice form starts with an empty details card.
* Fix: the details card only highlights a field when its value actually changes.

= 1.59.1 - 2026-10-13 =

* Fix: the assistant finds your pages again when a question's exact words are not on them.
* Fix: text chat keeps showing the assistant's reply if something on the page goes wrong.

= 1.59.0 - 2026-10-12 =

* Fix: voice form buttons keep collecting details after the greeting.
* Fix: a note for your team no longer gets saved into the visitor's name.
* Fix: the voice assistant saves an email once, even with capital letters.
* Fix: paid sites keep text chat when voice minutes run out.
* Fix: copying a button's shortcode copies the whole shortcode.
* Fix: on phones the chat window fills the screen, stays above the keyboard, and closes only from its close button.
* Changed: clearer setup messages when connecting fails, with a link to the setup video.
* Changed: the Chat Window settings are the same for every preset. A preset fills in starting
  values, your own changes stay yours when you switch presets, and "Reset to preset" brings back
  the preset's look.
* Changed: every color setting in the chat window now shows, whatever style you pick.
* Fixed: the chat window always uses your brand color from Settings > Brand. With the Neon style
  on the chat button, the chat window could take the button's glow color instead, even black.

= 1.58.3 - 2026-10-11 =

* Fix: a long button label stays inside the page on phones.
* Changed: the button preview is wider and shows a long label wrapping the way it does on your page.

= 1.58.2 - 2026-10-11 =

* New: the glow works with any button or chat bubble style, not only Neon. Turn it on with the Glow switch.
* Changed: a button's Opening message box is full width and grows with the text.

= 1.58.1 - 2026-10-11 =

* Fix: a button placed with the shortcode lines up with the page text instead of the left edge of the window.
* New: a Fill switch for buttons. Picking Outline turns it off and sets the label to the border color; you can change either afterward.
* Fix: a named button's Size box shows the saved size, and sizes edited there reach the page.

= 1.58.0 - 2026-10-11 =

* New: the Free plan. When a trial ends or a paid plan is canceled, your agent keeps answering by text, up to 50 AI conversations a month. Your SiteStaffr screens show a Free badge, this month's count and a Restore full access button, and you get one email a month if visitors were shown your contact form because the limit was reached.
* Changed: you name a new button in a SiteStaffr dialog instead of the browser's prompt box.
* Changed: the notice that voice minutes are used up shows on SiteStaffr screens only.
* Fix: Blog Agent topic suggestions and AI Visibility explain why a request was refused instead of showing an error code.
* Fix: the business profile no longer says authentication failed when the real reason was a plan limit.
* Changed: Knowledge Mode options now describe what each mode does without recommending one.
* Changed: the short business summary is called "Agent Summary" everywhere in the admin.
* Fix: page titles with "&" show correctly on the Knowledge tab.
* Fix: the warning about changed pages reads correctly when one page has changed.

= 1.57.0 - 2026-09-27 =

* New: Settings > Brand - set your brand colors, logo and a square icon once. Your chat button,
  chat window, lead emails and blog images use them, and each place can still be set on its own.
  Your brand colors appear as one-click choices in every color picker.
* New: Chat Window settings with four presets - Refined, Signature, Airy and Bold - and controls
  for the header, business initial or icon, message styles, background (including a Brand wash),
  corners, font ("Match my website") and labels, with a live preview. You can also pick your own
  colors for the header and messages.
* Changed: your brand color runs through the whole chat, and text on it switches between black
  and white automatically so it is always easy to read.
* Changed: lead emails come in your brand color and match your chat window.
* New: in the Neon style, set the icon's glow separately from the outline's. Choosing Neon turns
  your widget's color into the glow, and switching back turns it into the fill again.
* Fixed: choosing a widget style no longer replaces the colors you picked.
* Improved: the tooltip next to the chat button uses your brand color in every style.
* Fixed: the chat button's hover effect now works while the welcome tooltip is showing, and in the
  Neon style it uses the hover color you picked.
* Fixed: some themes and page builders restyled the chat's buttons and message box. The widget now
  keeps its own look on those sites.
* Fixed: the "voice AI minutes have been used up" notice stays closed once you close it, and no
  longer appears on sites whose voice is not limited.
* Fixed: several contrast and readability fixes in the Neon style and the chat window.

= 1.55.0 - 2026-09-26 =

* Changed: the form now opens as a pop-up sized to the screen instead of being squeezed into
  whatever column it sits in, and it scrolls inside itself so a long form always reaches its
  last question.
* Changed: the form takes the look of the button that opened it - its color on the heading and
  the border, and the full neon treatment when that button uses it. Nothing to set up.
* Added: Guided Forms. A form is a set of questions your agent asks one at a time — a name, a
  date, an address, whatever you need. Forms have their own tab under Widget & Button, with a
  list, create, duplicate and delete, and a count of which buttons use each one. Several buttons
  can share the same form, and a button edits the form it points at without taking you away from
  the button.
* Added: Ten question types — Name, Email, Phone, Website, Business name, Address, Date, Number,
  Choice and Custom text. The type does the work: it decides how the agent asks, whether it reads
  the answer back on a call, and how the answer appears on screen. Picking "Email" is the whole
  setup for an email question.
* Added: Date questions accept "next Tuesday" or "the 3rd" without making the visitor say it as a
  calendar date. Choice questions carry their options, so the agent can never offer something you
  do not do. Address can be set to city only.
* Added: Drag questions up or down to change the order the agent asks them in (or use the arrow
  keys on the handle).
* Added: A Choice question names its options when the agent asks, and shows them on the form.
  Long lists, like the 50 US states (up to 60 options), are matched rather than read aloud: say
  "FL" and Florida is saved.
* Added: Dates are saved as real dates: "tomorrow" or "next Tuesday" becomes the calendar date,
  worked out from your site's own date. Numbers are saved as digits, and a Choice only ever saves
  one of your options.
* Added: Anything a visitor asks the agent to pass on to your team is saved on the form's
  free-text question, so it reaches you.
* Added: Each question can be required or optional, and you can set what happens when a visitor
  asks something off-topic, plus your own wording for the opening message and the "you're all
  set" panel. All of that is tucked behind one "Wording and behavior" section that starts closed
  — most people will never need to open it.
* Changed: A working form needs no written instructions at all. The instruction box is still
  there for anything unusual, but a normal setup never has to open it.
* Changed: Every button you already have keeps working with nothing to do. One that collected
  details becomes a form of the same name, asking for exactly what it asked for before.
* Changed: whether a button collects anything is now a switch, and the form list shows your forms
  and nothing else.
* Fixed: The "you're all set" panel used to tell your visitors that our team would get their
  voice agent live. That was our copy in your widget. It now says something that fits any
  business, and you can replace it with your own.
* Fixed: A form that renames its fields is counted as a lead properly. One collecting "work
  email" and "mobile" took a complete lead and recorded nothing.
* Fixed: your plan's included voice minutes were read from a stale table in four places, so the
  header could say "of 700 minutes" while the usage screen said "of 600" for the same plan.
  Starter reads 100 minutes and Pro 600, matching what is sold.
* Fixed: a bad billing period could show a cycle years long, which made the usage chart
  unreadable.
* Fixed: on a voice call, the agent no longer hangs up right after asking "Is there anything else I
  can help with?", and a goodbye with one more sentence after it still ends the call.
* Fixed: a website address said out loud ("tek support dot net") is saved as a real address, and
  the visitor is never asked to repeat or reformat it.
* Fixed: the closing line no longer says the team will reach out "about your reason".
* Fixed: sites exempt from usage limits no longer show only a contact form when their minute counter reaches zero.
* Fixed: sites exempt from usage limits keep the voice option when their minute counter reaches zero.
* Improved: the voice agent returns a visitor's greeting.
* Fixed: the voice agent asks the visitor to confirm their phone number or email after reading it back.
* Fixed: the voice agent no longer asks visitors why they are reaching out after they have already said so.
* Improved: voice conversations respond faster when a visitor gives their name or contact details.
* Fixed: voice conversations no longer get stuck listening after the visitor has finished speaking.
* Fixed: voice conversations now always end with a spoken goodbye before the call closes.
* Fixed: visitors no longer see a technical error message during some voice conversations.

= 1.54.1 - 2026-09-15 =

* Fixed: accounts that are not metered no longer see a low-balance warning, or an offer to buy
  minutes they do not need. The warning said voice would pause when the balance ran out; on
  these accounts it never does, and the "Next Reset" date on Usage & Billing now reads
  "Unlimited" rather than naming a day nothing happens on.
* Fixed: the button settings no longer say a button collects email by default on every
  channel. Text chat asks for name, phone and email; a voice call asks for name and phone and
  asks for email only if the caller would rather not give a phone. Add the fields to a button
  to collect all of them every time.
* Fixed: the setup wizard no longer promises to teach your AI "everything about your
  business". It reads your main pages to start, and you can add more pages anytime under
  My AI Agent.
* Added: the last setup screen links to what your AI learned, and the Knowledge page shows
  how many of your pages it has read (for example "12 of 38") instead of a bare count.
* Added: the dashboard tells you when your AI has read fewer than half of your pages, so it
  can't answer questions about the rest. You can dismiss the reminder; it comes back only if
  more pages go unread.
* Fixed: removed an old behind-the-scenes action that could rewrite your business summary and
  profile from pages your agent had not re-read. Everything you can press already reads your
  pages first, so nothing you use day to day changes.
* Added: the Detailed Business Profile screen now tells you when pages have changed since your
  agent last read them, the same way Settings already did for your Agent Summary. Pressing
  "Update from my website" reads those pages before it rewrites anything.

= 1.54.0 - 2026-09-15 =

* Added: when you connect your site to SiteStaffr, it can now prove the site is really yours.
  SiteStaffr shows your site a one-time code and then checks that your site displays it back.
  There is nothing for you to copy, paste or set up, and it happens during setup in about a
  second.
* Fixed: until now, whoever registered a web address with SiteStaffr first kept it, even if they
  did not own the site, and the real owner had no way to claim it back without contacting us.
  This release is the part of that fix that lives in the plugin.
* You will not notice any change yet. The check stays switched off on our side until enough
  sites are running this version, because a site on an older version cannot answer the request.

= 1.53.19 - 2026-09-14 =

* Fixed: an update that does not finish copying can no longer take your whole site down.
  WordPress installs a plugin by deleting the old files and copying the new ones in, and puts
  the previous version back the same way if that fails. Neither step is all-or-nothing, so a
  server that runs out of disk space or time partway through could leave SiteStaffr
  half-replaced — and the site then showed "There has been a critical error on this website"
  instead of loading. Not just the SiteStaffr features: the whole site, including pages with
  nothing to do with the plugin.
* SiteStaffr now checks its own files are present before it starts. If any are missing it stays
  switched off and shows a notice in your dashboard naming them, while the rest of your site
  carries on working normally. Reinstalling the plugin over the top repairs it. Your settings,
  conversations and leads live in the database and are never touched by this.
* The check runs once after each update rather than on every page load, so it costs your
  visitors nothing.

= 1.53.18 - 2026-09-11 =
* Fixed: Your site now reports one steady web address to SiteStaffr, so a connection that worked on one page load cannot quietly fail on the next. Some hosting setups hand WordPress a plain http:// address on some requests and a secure https:// one on others. SiteStaffr treated those as two different sites, which caused intermittent authorization failures: 500 of them in a single week across two sites. The address is now taken from the one saved in your WordPress settings, so it stays the same on every request. Multisite, subdirectory installs and a fixed site address in wp-config all continue to work as before.
* Fixed: Two related problems inside the plugin itself. A security token could be issued under one form of your address and then rejected when checked against the other, and a page served from cache could keep handing out the old form of the address long after the fact.

= 1.53.17 - 2026-09-10 =
* Added: A recap now tells you when a contact detail is in doubt. If the last email address a visitor gave is not the one that ended up on the record, the recap opens with "Please check the email address before replying" and points you to the conversation. It only flags the disagreement: nothing changes the contact detail itself, and your leads list, CSV export and Salesforce records are left exactly as they were.
* Changed: The safety net that picks up a contact detail the agent heard but never saved now runs on every conversation, not only on conversations started from a button with its own fields. An ordinary chat or call can now have a dropped name, phone number or email recovered from what the visitor actually said. It still only ever fills in a blank, so a detail that was captured is never overwritten.

= 1.53.16 - 2026-09-10 =
* Changed: You now choose which of your brand colors leads a blog featured image, instead of it being whichever swatch you typed first. Each color swatch has a "Dominant" option, and a "Balanced" option leaves no single color leading. Before, the first swatch in the list was the dominant one and the rest were accents, which was only mentioned on the "Use my brand colors" switch and could not be changed without deleting every swatch and entering them again in a different order. Your choice is saved as the color itself rather than its position, so adding or removing a swatch never moves it, and recoloring the swatch you marked keeps it marked. If you have not set this, nothing changes: your first swatch stays dominant, and the screen now shows you that.

= 1.53.15 - 2026-09-07 =
* Fixed: If a reply fails to come back, the chat now says so and invites you to send the message again. Before, a turn that came back empty looked exactly like a finished one: the typing indicator simply disappeared and nothing arrived, with no way to tell that anything had gone wrong. On one conversation a visitor gave their phone number, saw no reply, and left, and the enquiry was never recorded as a lead.

= 1.53.14 - 2026-09-07 =
* Fixed: On voice calls the agent stays in the language the visitor is speaking, English included. A reminder attached to every knowledge lookup and every internal step was worded in a way that told the agent English was not its reply language, so an English speaking visitor could get answers in Spanish or French and had to keep asking for English.

= 1.53.13 - 2026-09-06 =
* Added: The voice widget now says "Connecting to AI Assistant..." while a call connects, so visitors are told they are speaking to an AI even on sites that have renamed or hidden the tooltip.

= 1.53.12 - 2026-09-06 =
* Added: The chat panel header now carries an "AI assistant" line beneath your business name, so visitors can see what they are talking to.

= 1.53.11 - 2026-09-01 =
* Fixed: "Check again" on the Updates screen now really does check for a new SiteStaffr version. It was only ever consulting a copy of the release details that is kept for twelve hours, so if your site happened to refresh that copy shortly before a release came out, the update stayed hidden until the next day and there was no way to ask for it sooner.

= 1.53.10 - 2026-08-31 =
* Fixed: Once the agent has taken a visitor's details, it stops asking for them. On a voice call it had taken a name, a phone number and an email, confirmed all three, and then asked for contact details three more times, at one point offering a choice of "phone or email" while already holding the phone. Details it has are now treated as settled and closed for the rest of the conversation, and when a visitor asks for a follow-up on something new the agent simply notes it rather than starting to collect all over again.

= 1.53.9 - 2026-08-30 =
* Fixed: On voice calls, any extra field your button collects beyond a name, phone and email now saves and appears on screen. A business name or a website address was being asked for, answered, and then quietly discarded. Text chat was never affected.

= 1.53.8 - 2026-08-30 =
* Fixed: A detail the agent has already heard is no longer lost if the visitor hangs up before confirming it. When a conversation ends with fields still empty, the transcript is checked once for anything the visitor actually said.
* Changed: On voice calls the agent now only reads back a phone number or an email address. Names, business names and other details are taken down and acknowledged as you go, which makes the conversation shorter and removes the moment where an answer could be lost.

= 1.53.7 - 2026-08-30 =
* Maintenance: packaging release, with no functional change since 1.53.6.

= 1.53.6 - 2026-08-30 =
* Changed: A button that collects details now opens by asking its first question straight away, instead of saying it is about to ask. The question is built from the first field you declared.

= 1.53.5 - 2026-08-30 =
* Added: A button that starts by collecting details now has a sensible opening message of its own, so it no longer opens by asking how it can help when it is there to take a few details. Write your own under Widget & Button to name what the form is for.

= 1.53.4 - 2026-08-30 =
* Fixed: completes the 1.53.3 voice fix. The browser was not being told which stage the conversation started in, so a collecting button's voice call still behaved as though it were just greeting.

= 1.53.3 - 2026-08-30 =
* Fixed: A button set to start by collecting details now does that on voice calls too, not only in text chat, and it speaks its own opening message instead of your site's general greeting.

= 1.53.2 - 2026-08-30 =
* Fixed: A button placed with the older `persona="..."` spelling of the shortcode now uses that button's settings in the browser too. It was reaching the AI correctly but falling back to your default button on the page itself, so any extra fields it collects and its own opening message were ignored.

= 1.53.1 - 2026-08-30 =
* Added: A button can now start the conversation by collecting the details it asks for, instead of waiting for the visitor to ask a question first. Turn it on under Widget & Button, in "What this button collects".
* Added: A button can have its own opening message, so a button built for one job no longer opens with your site's general greeting.
* Fixed: A button that collects details beyond a name, phone and email now tells the AI about all of them on every turn. Extra fields such as a business name or a website address were being captured but left out of the list the AI works from.
* Fixed: "Interested in" on the Conversation Details screen no longer runs a label and a value together, for example showing a visitor's name where a short summary belongs.

= 1.53.0 - 2026-08-30 =
* Fixed: On a phone, opening the keyboard to type no longer pushes the chat header and greeting off the top of the screen. The panel now fits the space the keyboard leaves, and the conversation scrolls under a header that stays where it is.
* Fixed: Voice conversations stay in the visitor's language after the agent looks something up. Searching the website used to switch the agent to English mid-conversation, because the information it found is written in English.
* Fixed: The same language slip could happen when the agent moved between answering questions, taking a visitor's details, and saying goodbye. All three now keep the visitor's language.

= 1.52.17 - 2026-08-29 =
* Maintenance: packaging release, with no functional change since 1.52.15.

= 1.52.15 - 2026-08-29 =
* Fixed: When a visitor tells the voice agent they would rather not give an email or a phone number, that answer is now remembered and the agent never asks for it again, including after it moves between answering questions and taking their details.
* Fixed: The voice agent no longer asks a visitor for their availability or how they prefer to be contacted, neither of which it can save.

= 1.52.14 - 2026-08-29 =
* Maintenance: packaging release, with no functional change since 1.52.13.

= 1.52.13 - 2026-08-29 =
* Added: You can choose a different image style for a single post when you generate it, without changing your saved default.

= 1.52.12 - 2026-08-29 =
* Added: Hovering an image style now tells you what that style is best suited for, so you can pick by the kind of business you run rather than by the name of the art style.

= 1.52.11 - 2026-08-29 =
* Changed: The image style samples now show the SiteStaffr robot as it actually looks, and the Clean 3D Render sample is brighter so it is easy to tell apart from Cinematic.

= 1.52.10 - 2026-08-29 =
* Fixed: The large image-style preview now appears in the same place for every style, instead of shifting position and, on one of them, sitting partly outside the panel.

= 1.52.9 - 2026-08-29 =
* Fixed: The Cinematic style sample is brighter and framed like the others, so the samples now look like a consistent set.

= 1.52.8 - 2026-08-29 =
* Changed: The image styles now all describe the look of the image. "Warm Lifestyle" has been removed — it described who was in the picture rather than how it looks, so it was impossible to tell apart from Photographic. Use the Image direction box for that, e.g. "Always include a person".

= 1.52.7 - 2026-08-28 =
* Added: A sixth image style, Cinematic — moodier and more dramatic than the bright, clean Photographic look.
* Fixed: The Abstract Minimal sample now shows what that style really produces, instead of looking almost the same as Editorial Illustration.

= 1.52.6 - 2026-08-28 =
* Changed: The image style samples now use one consistent colour scheme, so the only difference you see between them is the art style itself.

= 1.52.5 - 2026-08-28 =
* Fixed: The image style samples refresh properly after an update instead of showing cached older versions.

= 1.52.4 - 2026-08-28 =
* Changed: The image settings now appear only when "Generate featured images" is switched on.
* Changed: Hover an image style to see a large preview — the small samples were hard to judge.
* Changed: The style samples now show the same character drawn in each style, so you can see what each one actually does.

= 1.52.3 - 2026-08-28 =
* Fixed: Scheduled blog posts no longer fail when "Use my logo" is switched on. Generating a post from the Blog Agent screen always worked; only Autopilot's scheduled runs were affected.

= 1.52.2 - 2026-08-28 =
* Changed: Internal build update. No changes to how the plugin works.

= 1.52.1 - 2026-08-28 =
* Changed: Internal build update. No changes to how the plugin works.

= 1.52.0 - 2026-08-28 =
* Added: Choose how your blog post images look. Blog Agent → Settings now has an image style (Photographic, Warm Lifestyle, Editorial Illustration, Clean 3D Render or Abstract Minimal), with example thumbnails so you can see each one before you pick.
* Added: Choose the shape of your featured images. Wide 16:9 is the new default, with landscape, square, tall and portrait also available.
* Added: Use your logo in generated images. Your real logo is handed to the image generator as a reference, so it appears as it actually is rather than being redrawn from a description. It is found automatically from your site logo or site icon, and you can pick a different one.
* Added: Use your brand colors in generated images. Add up to five swatches; the first is used as the dominant color and the rest as accents.
* Added: An Image direction box for anything else you always want, or never want, in your images.
* Changed: Featured images are no longer square. They were 1024x1024, which most themes then crop to a wide banner — cutting apart whatever had been composed. New posts default to 16:9.
* Fixed: Generated images no longer contain invented, garbled brand names or made-up signage.

= 1.51.0 - 2026-08-27 =
* Fixed: The fields a button collects now reach the visitor's screen, the recap and your dashboard. They were asked for, answered, and then quietly dropped.
* Fixed: The details card a visitor sees while answering follows the fields that button collects, instead of a fixed list.
* Fixed: A captured lead counts as a lead whatever you named the button. Conversations from a button named "onboarding" were being left out of your dashboard.
* Fixed: Leaving the website question unanswered no longer records a website of "https://".

= 1.50.1 - 2026-08-27 =
* Fixed: A button named "onboarding" opened its chat with SiteStaffr's own greeting instead of yours. It now uses your greeting, like every other button.

= 1.50.0 - 2026-08-27 =
* Added: A button can declare what it collects. Under "What this button tells the AI", list the fields you want — their business name, their website, whatever the button is for — and the AI can capture them. Leave it empty and the button collects the usual name, phone and email. Telling the AI to ask for something in the instructions is not enough on its own: it can only save an answer to a field named here.

= 1.49.1 - 2026-08-27 =
* Fixed: A button's shape is its own. Choosing a preset with a border radius (Pill, Rounded, Square) changed the shape of your other buttons instead of that one — the radius was never saved onto the button, so it fell back to your site-wide setting.
* Fixed: Opening a button now refills the corner radius boxes with that button's values. They used to keep showing the last button you looked at.

= 1.49.0 - 2026-08-27 =
* Added: "Edit these", under a button's "From your business" list, opens your site-wide instructions in a dialog instead of sending you to My AI Agent and losing the button you were configuring. Same editor, either way. With no global instructions yet, the control is disabled and says so.
* Fixed: A button's style preset no longer reverts to the Default button's look. The change saved, but the screen kept the pre-save copy, so reopening the button re-displayed the old style and wrote it back over the edit.
* Fixed: An edit made a moment before switching buttons now lands on the button it was made on, not the one just opened.
* Fixed: Collapsing a button's card can no longer repaint the Default button.

= 1.48.0 - 2026-08-27 =
* Added: A button can now differ from your business-wide instructions. Each button lists them under "From your business" with a switch on each — turn one off and it stops applying to that button only.
* Added: Collect contact details and Ignore sensitive info can each be set per button, or left to follow your site setting.
* Changed: One instruction can be up to 2,000 characters and is never split.
* Fixed: A button's style preset is its own. Setting Neon on one button used to skin every button on the page.

= 1.47.1 - 2026-08-26 =
* Added: Buttons you can create, style and instruct. Widget &amp; Button → Button is now a list: it starts with your Default button, and "Add a Button" adds as many more as you need. Each keeps its own look and its own instructions to the AI. Drop one on a page with [sitestaffr_button preset="agency-inquiries"].
* Added: Instructions are a list of directives, each with its own on/off switch, the same way Custom Instructions work on the My AI Agent screen. Buttons start collapsed; open the one you want to edit.
* Fixed: The Neon preset made the button's label and icon near-black, because both took the background color — which under Neon is the dark tube itself. They now follow your Icon color, matching what Neon has always rendered on the live site.
* Added: A button can collect its own contact fields, and can send its recaps to its own address.
* Added: Duplicate a button, or copy just the appearance from another one and leave its instructions alone.
* Added: Google Analytics now tells you which button produced a lead, via a new sitestaffr_button_key dataLayer variable on every event.
* Changed: Every conversation event now carries the page URL and title. The two lead events previously carried neither.
* Note: Nothing changes on upgrade. Existing shortcodes keep rendering exactly as before, and a shortcode naming a deleted button falls back to the Default button rather than breaking the page.

= 1.45.1 - 2026-08-23 =
* Added: Four new widget icons — a typing bubble, a speech bubble, an AI sparkle and a voice waveform. They take your Icon color like the others.
* Changed: New installs now use the typing bubble by default, so the widget says "type to us" at a glance. If you have already picked an icon, yours is untouched.
* Changed: The icon list now starts with the text ones and ends with the SiteStaffr logo.
* Changed: The Neon preset now uses the Soft shape instead of a circle.
* Removed: The Headset icon is no longer offered — it suggested a phone channel we do not have. If you are using it, it keeps working exactly as before.

= 1.44.1 - 2026-08-22 =
* Fixed: With the Neon preset, the icon showed as black and changing the Icon color had no effect. The Icon color now works, and the glow color is used only when you have not set one.
* Fixed: The Brand color box no longer picks up Neon's dark background, which could turn your glow black the next time you applied the preset.

= 1.44.0 - 2026-08-22 =
* Added: A "Neon" style preset for your widget and your button, alongside Round, Soft, Rounded, Square and Outline — a glowing edge around a solid surface.
* Added: Glow color and glow strength controls under Advanced customization, so you can tune the effect rather than take it as-is.
* Added: Neon uses your own background color. It fills in a dark one to start with, and you can change it to anything — including a light color, which now gets dark text automatically so it stays readable.
* Changed: The Phone icon is no longer offered. SiteStaffr has no phone channel and the icon suggested visitors could call you. If you are already using it, it keeps working and is labelled "Phone (retired)".
* Fixed: The icon no longer disappears when you hover the widget. Choosing Outline and then another preset left a hover color behind that matched the new background exactly.
* Fixed: Saving your Button settings no longer changes your Fixed Widget's style, or the other way around.


= 1.42.17 - 2026-08-18 =
* Changed: Your Detailed Business Profile moved to My AI Agent → Blog Agent → Profile, on its own tab. Only the Blog Agent and AI Visibility ever read it, so it now lives with them instead of on the Settings screen.
* Changed: Settings keeps the Agent Summary — the short text your voice and chat agent reads in every conversation — and is a shorter screen for it.
* Changed: The Agent Summary box now fills the space the Detailed Profile left behind, instead of sitting above a large empty area.
* Changed: The Detailed Profile and everything around it use the full width of the screen.
* Changed: Each box is updated from its own screen. Settings updates your Agent Summary; Blog Agent -> Profile updates your Detailed Profile, with its own button and automatic option. Neither one touches the other.
* Changed: If you had automatic updates switched on, both boxes stay switched on after upgrading.
* Changed: Every settings screen now saves as you change it — six Save buttons are gone. Your Detailed Profile, Blog Agent settings, tracked prompts, voice greeting and both Widget & Button sections all save on their own, the way Settings already did.
* Changed: Adding manual knowledge, adding a custom instruction and the last step of setup still have a button, because those create something rather than change a setting.
* Fixed: Saving Business Information can no longer wipe your Detailed Profile.

= 1.42.13 - 2026-08-17 =
* Fixed: Content edited inside a page builder no longer shows as up to date when it is not. Builders that store their content outside the page itself, such as Slider Revolution, never change the page's modified date, and that date was the only thing deciding whether your agent had read the latest version. Knowledge kept saying Synced while the live page drifted.
* Fixed: Your agent now re-reads a few pages each update to confirm they still match what it indexed, so a change made inside a builder gets picked up. Pages already indexed are not re-read all at once when you update the plugin.

= 1.42.12 - 2026-08-17 =
* Added: Settings now has an Email Notifications section — one place for every email SiteStaffr sends, with an on/off switch per event, grouped by who reads them. Any event can be pointed at its own address with "Send elsewhere".
* Added: The AI visibility report and the "your agent stopped answering" alert can now be configured at all. The report previously used the Blog Agent's recipients without saying so, and went nowhere if no blog email was set; the alert went to your WordPress admin address, which on an agency-built site is the developer.
* Changed: Email addresses are edited in one place instead of three. The Voice & Text and Blog Agent screens now link to Settings.
* Changed: Blog posts ready to review and blog posts published can go to different people.
* Changed: Nothing changes destination when you upgrade. If you never set a blog email, those notifications start switched off — which is what they already did — and one click turns them on.

= 1.42.11 - 2026-08-17 =
* Changed: Settings saves as you change it. The "Update Business Information" button is gone — your name, phone, hours and profile text all save on their own, and the card tells you when it saved.
* Changed: Business Profile now has one control instead of three. An "Update automatically" toggle and an "Update now" button sit side by side below your profile text, running the same thing. The separate rewrite link and checkbox are gone.
* Changed: Updating asks before it replaces wording you have written. Empty boxes are written straight away.
* Changed: Nothing reads your site on a schedule any more. With the toggle on, an update runs a few minutes after you publish or edit a page, and a burst of edits produces one update rather than one per save.
* Fixed: A setting changed and then abandoned is no longer lost silently.
* Fixed: The update button rendered without its styling.

= 1.42.10 - 2026-08-17 =
* Added: One action for keeping your agent current — "Update what my agent knows" reads your new and updated pages so the AI can answer from them. Previously the only button that did this in the right order was inside the setup wizard, which you cannot get back to once setup is done.
* Added: Automatic daily indexing, so new and edited pages are read without anyone pressing anything. Note that content edited inside a page builder does not always update the page's modified date, and changes like that cannot be detected this way.
* Added: An opt-in for automatic profile updates, off by default. Ticked, it also rewrites your Summary and Detailed Profile from your website content whenever it changes. Left alone, nothing ever rewrites what you wrote there.
* Changed: The Business Profile notice now counts pages your agent has not read yet and points at the action that reads them. It previously counted pages published since the profile was written and told you to regenerate the profile — which rewrote your text and indexed nothing.
* Changed: "Generate Profile" is now an advanced control, "Rewrite profile from current knowledge", with copy saying it does not read anything new.
* Fixed: The knowledge figure on the dashboard counted a re-synced page as out of date, and counted page-directory entries as if the page had been read. It now matches what the plugin actually indexes.

= 1.42.9 - 2026-08-15 =
* Fixed: Your agent now learns from the pages visitors actually ask about. On a new site, the job that picks which pages the agent reads was sharing a page list with the job that writes your business description — and that list deliberately skips testimonials, reviews, success stories, case studies, before-and-after and results pages. That is right for a description, which should not read like marketing copy, and exactly backwards for the agent's knowledge, where those are the pages visitors ask about most. The two now use separate lists.
* Fixed: Raised the page limit for knowledge from 20 to 100. Seeding stopped at 20 pages regardless of how big the site was, which left larger sites with a small fraction of their content indexed.

= 1.42.8 - 2026-08-15 =
* Fixed: The AI could name a page and then refuse to link to it, most visibly while it was taking a visitor's contact details. Sites that had not indexed any content yet were telling the AI they had no page links available, so it named pages in plain words even when a working link was available for that same answer.
* Fixed: An empty page list is no longer remembered for an hour. A single empty result could silently disable every page link on the site until it expired, with nothing reporting it.

= 1.42.7 - 2026-08-15 =
* Changed: Build and packaging changes only. No functional change for sites installed from WordPress.org.

= 1.42.6 - 2026-08-14 =
* Fixed: Voice now checks an email address before saving it. A spoken email could be stored with no @ in it at all and reach your team inside a recap that read like a qualified lead. Visitors are also no longer asked for an email more than twice — being asked repeatedly is what produced the unusable values.
* Fixed: Links in an AI chat message now open in a new tab, and following one no longer ends the conversation. Previously a visitor who had just agreed to be contacted could click a link and the conversation would end before their details were collected, so your team received a follow-up request with no way to follow up.

= 1.42.5 - 2026-08-14 =
* Fixed: Pages built with a page builder can now be described and linked properly. The agent had only the page title to work with, so it could name the page but not say anything useful about it — even when the page's real text had already been indexed.

= 1.42.4 - 2026-08-13 =
* Fixed: Pages built with a page builder now get a proper directory entry. Their text is stored outside the usual place, which made the agent much less likely to offer the page as a link. It now reads what a visitor actually sees on the page.

= 1.42.3 - 2026-08-13 =
* Fixed: The agent could offer a link to something that was not a real page. Testimonial sliders and similar building blocks are stored as their own hidden records and were being treated as pages a visitor could visit. Anything without a real web address is now left out, and any entries created under the old rule are cleaned up automatically when you update.

= 1.42.2 - 2026-08-13 =
* Fixed: The page directory's progress read "Building… 38 of 38 done" and stayed there while it was still working. It now counts what is left to do.

= 1.42.1 - 2026-08-13 =
* Fixed: The page directory now builds itself and tells you how it is going. An existing site got nothing until someone found the "Build page directory" button, and clicking it said "38 pages queued" and then went silent. The first build now starts on its own and the progress keeps counting.
* Fixed: A page published without a title is now filed under its web address instead of being rejected, so the agent can still match it by meaning rather than only by an exact word.

= 1.42.0 - 2026-08-13 =
* Added: Page directory. Every published page gets a one-line entry your agent can use to send a visitor straight to that page with a working link — including pages the agent has never read in full, such as a photo gallery, which is exactly where it was failing before. Build it from Knowledge → Build page directory; after that it keeps itself current as you publish, edit and delete pages.
* Fixed: A routine content re-sync no longer wipes a page's directory entry, which would leave the page indexed but unlinkable.

= 1.41.1 - 2026-08-13 =
* Fixed: The voice minute add-on now shows its current price of $20 for 60 minutes. wp-admin had kept advertising $10 for 50 minutes, so the buy window quoted less than you would actually be charged. The running total as you change the quantity was affected too, not just the first line.

= 1.41.0 - 2026-08-12 =
* Added: After-hours conversations on Usage & Billing — the share of conversations that arrived while you were closed, including how many of them were qualified leads.
* Added: Top pages on Usage & Billing — which pages start conversations, and which ones produce qualified leads.
* Added: Both appear in your shareable usage report, so you can hand the proof to your team or agency without giving them a login.
* Fixed: Plan prices and included voice minutes in wp-admin now match current pricing — Starter $29 (100 voice minutes), Business $69 (300), Pro $129 (600), each with unlimited AI text chat. The Usage & Billing page and the setup wizard had kept showing the old figures.

= 1.40.3 - 2026-08-11 =
* Fixed: Cancelling no longer sends you an email saying a payment failed. If you cancel a site on purpose, nothing has gone wrong and there is nothing to fix — so you now hear nothing. That email is only sent when a payment genuinely fails and your agent stops because of it.
* Fixed: Sites on a complimentary plan are no longer told their agent has paused when it is answering normally.

= 1.40.2 - 2026-08-10 =
* Fixed: Voice conversations are no longer over-counted when a visitor leaves the page open. If someone started a voice chat, switched to another tab and closed their browser hours later, all of that idle time could be counted against your minutes. Only the conversation itself counts now.

= 1.40.1 - 2026-08-10 =
* Fixed: A blog post that fails partway through writing no longer loses its topic. The topic returns to your Upcoming Topics list and is written on the next run, instead of disappearing.

= 1.40.0 - 2026-08-10 =
* Security: Links to conversation transcripts now expire. The "view conversation" link in your notification emails used to work forever, for anyone who had it — so a forwarded email or an old mailbox left a private conversation readable indefinitely. New links last 30 days, and the share link on a conversation lasts 14 days. Every email sends a fresh one.
* Security: If a transcript link is ever shared somewhere it shouldn't have been, every outstanding link can now be switched off at once — including your leads page link, which previously could not be switched off at all. Ask SiteStaffr support to do this; there is no button for it yet. Your leads link changes when they do, and the new one arrives in your next lead notification email.
* New: You'll now be emailed if your agent stops answering visitors. If a payment fails, a trial ends, or you run out of minutes, your agent pauses — and until now the only place that showed was the WordPress dashboard. It's easy to miss, because a paused agent doesn't look broken: visitors still see your contact form and you still get their messages, they just don't get answers. You now get one email telling you exactly what happened and a button to fix it without logging in, and another when your agent is answering again. One email per problem, not a daily nag.
* New: You can now choose what you get emailed about. Under My Agent → Notifications, "Email Me About" lets you pick every conversation (the default, unchanged) or qualified leads only — conversations where the visitor left a name plus a phone number or email. Either way every conversation still appears in your dashboard; this only changes what lands in your inbox.
* Security: Transcript links sent to Salesforce now expire after 30 days instead of 90, matching the links in your own emails.
* Fixed: You can now re-sync a lead that already reached Salesforce. Previously only failed leads could be retried, so if the conversation link in a Salesforce record ever stopped working there was no way to refresh it.
* Note: Links in emails sent before this update keep working until 30 September 2026, so nothing breaks in your inbox today. After that they show a short page explaining that the link has expired and where to find the conversation instead.

= 1.39.3 - 2026-08-08 =
* Fixed: Your AI is much more likely to get a caller's email address right. Once someone had given a name and a phone number, the AI treated the message as finished — so if they offered an email later in the call, it was taken down without being spelled back or confirmed. Callers who carefully spelled their address out could still end up in your inbox with it wrong by a letter, and the AI would keep re-checking details it already had instead of noting the new questions they'd asked. It now returns to taking details properly whenever something is still missing.
* Fixed: On a call, the AI no longer reads the dashes in a phone number out loud when it repeats it back to a caller.
* Fixed: A trial that runs out mid-visit no longer leaves the chat window silently doing nothing. Visitors now see the contact form straight away instead of waiting on a widget that had stopped responding.

= 1.39.2 - 2026-08-06 =
* Fixed: Your AI is less likely to finish taking a message before it has a phone number or email. Behind the scenes it is given a running note of which of a visitor's details it has collected so far — but when it had none yet, that note was left out altogether instead of saying "nothing yet". A voice agent could read the silence as "everything is already on file" and wrap up early, leaving you a lead with a name and no way to reach the person. It now says so plainly.

= 1.39.1 - 2026-08-04 =
* Fixed: Chat answers can no longer show broken link text. If the AI didn't have a real page URL to work from, it could still write link markup — which reached visitors as raw brackets like "[Patient Images](#)" rather than anything clickable. That now renders as ordinary text, and the AI is no longer asked for a link when your site hasn't given it one to use.
* Changed: Links in chat answers open in the same tab instead of a new one.
* Added: When a visitor follows a link from the chat, the conversation record now reads "Visitor clicked a link" instead of "Visitor left" — so you can tell someone who took up a suggestion apart from someone who simply left.

= 1.39.0 - 2026-07-29 =
* Added: Your AI can now answer "where can I find that?" with a real link. When a visitor asks where something lives on your site — a gallery, a form, a service page — the chat replies with a clickable link to the actual page instead of describing where to look. Links come only from your site's own pages; the AI can never invent a URL.

= 1.38.0 - 2026-07-28 =
* Added: Your Business Profile now tells you when it has fallen behind your site. Publish a new page — a new location, a new service, a new product — and Settings shows a note next to Generate Profile saying how many new pages your profile hasn't seen yet. Regenerating stays your call; nothing is ever overwritten automatically. Blog posts deliberately don't trigger it, so a site running Blog Agent on autopilot isn't nagged every week.
* Fixed: Pages built from a theme template can now be linked to by the Blog Agent. Pages whose content lives in a PHP template — typical for landing and feature pages — report no words to WordPress, so the Blog Agent read them as empty stubs and would never link to them. They now carry the text already stored in your knowledge base, falling back to the page's SEO description.
* Fixed: The Blog Agent gathers link candidates as recent posts and recent pages separately, so on a site that publishes frequently your evergreen pages no longer age out of the list within weeks.
* Fixed: Hand-editing your Business Profile now records when it changed. Previously only AI generation did, which would have made every manually written profile look permanently out of date to the new note above.

= 1.37.0 - 2026-07-27 =
* Added: Native Salesforce integration — connect your org once from Settings → Integrations and every qualified lead your AI captures is pushed to Salesforce automatically, with name, contact details, what they wanted, and a link back to the conversation. No Zapier or middleman service required.
* Added: Per-lead sync status on the Conversation Details → Captured Lead card, with a Retry action for any lead that didn't make it across.
* Changed: The integration stays completely inert until a site connects — no extra work for sites that don't use Salesforce. Disconnecting is one click and stops the push immediately.
* Fixed: A blip from the Salesforce status endpoint no longer causes a lead to be silently dropped.
* Note: Salesforce shows a "Security Warning" on its consent screen for any app distributed outside AppExchange. This is expected, and the Connect card explains it beforehand.

= 1.36.4 - 2026-07-24 =
* Fixed: Blog Agent — a post delivered via the pull fallback no longer reports as a failed generation. When a host's bot protection refused the signed push, you were shown a raw "Delivery failed" error even though the pickup cron imported the finished post minutes later. The job now waits for the pickup instead of reporting failure.

= 1.36.3 - 2026-07-24 =
* Fixed: Voice — the AI no longer talks over visitors who are dictating contact details. Turn-taking sensitivity is now lower while collecting contact info (visitors pause mid-recall when giving digits or spelling an email address) and unchanged everywhere else.

= 1.36.2 - 2026-07-23 =
* Added: AI Visibility "Suggest prompts" — proposes fresh prompts to track, targeted at the queries where competitors are beating you (based on your latest check's misses and competitor list). Review and add the ones you want.

= 1.36.1 - 2026-07-23 =
* Changed: Redesigned the AI Visibility tab into a compact analytics console — a score + per-engine stat band over a two-column "By prompt" table and "Who's beating you" list, then your editable prompts. Cleaner, denser, and consistent with the rest of the admin. New sites get a "Run first check" button instead of a blank card.

= 1.36.0 - 2026-07-22 =
* Added: AI Visibility tracker (Blog Agent) — see whether Perplexity, ChatGPT, and Gemini cite or mention your business when people ask about you. A new "AI Visibility" tab shows a "Visible in X of N AI answers" score with a month-over-month trend, a per-engine breakdown, a per-prompt drill-down, and a "Who's beating you" competitor roll-up.
* Added: Tracked prompts are auto-seeded from your business profile (branded + local/unbranded) and are fully editable, up to 10.
* Added: Monthly no-login email report — headline score, trend, per-engine breakdown, top competitors, and your biggest gap — plus an "Email me this report" button to send it on demand.
* Added: Visibility checks run automatically once a month, with on-demand checks available from the dashboard.

= 1.35.0 - 2026-07-20 =
* Added: New-lead notification emails lead with a contact card — the visitor's name, what they wanted, and one-tap Call and Email buttons — so you can follow up right from your inbox.
* Added: Qualified leads stand out with a "Qualified Lead" badge and a "New Lead" subject line; ordinary conversation emails drop the redundant "New Conversation" badge.
* Added: The public Qualified Leads sheet now has a per-lead handled/follow-up state with All / Follow-up / Handled filter tabs and a one-tap "Mark handled" — work your leads from your phone, no WordPress login. CSV export gains a Handled column.
* Changed: The Usage & Billing conversations card now breaks down by Voice vs Text; spam/low-quality conversations the system screened out move to a secondary count.
* Changed: The dashboard "Followed up" control and the public sheet now share one follow-up state, so they stay in sync — and opening a conversation to read it no longer clears a lead that still needs a reply.

= 1.34.11 - 2026-07-15 =
* Fixed: Conversation recaps show the divider and highlighted callout before the "Suggested follow-up" again, in both the dashboard and the shared conversation link.
* Fixed: Short conversations where a visitor asked one question and got one answer now get a real recap instead of "no details collected."
* Changed: A "Suggested follow-up" is only added when the visitor left a phone number or email — no more follow-up prompts you can't act on.
* Changed: Text-conversation duration now measures the actual back-and-forth (it starts when the visitor sends their first message, not when the chat opens).
* Changed: Notification emails no longer repeat how the conversation ended — that detail stays on the conversation transcript.
* Changed: Usage & Billing counts voice minutes only; text conversations no longer draw down your minute balance.

= 1.34.9 - 2026-07-14 =
* Changed: Follow-ups replaces "Needs your attention" — only unread conversations where the visitor left contact info, shown as message slips with the visitor's name, a recap of what they wanted, tap-to-call and tap-to-email, a View conversation link, and a Followed up button.
* Changed: Brief, no-message conversations collapse into one expandable "N brief conversations — no message left" line per day, so real leads aren't buried.
* Changed: The two duplicate conversation lists are now one Activity feed, grouped by day with voice/text icons; unread conversations are tinted to stand out.
* Added: Agent Health panel — at-a-glance status for the agent, the widget's visibility on your site, knowledge freshness (with one-click re-sync), and the live service connection.
* Changed: The AI Minutes tile gains a balance ring, and the Conversations and AI Minutes tiles link straight to Usage & Billing.

= 1.34.0 - 2026-07-14 =
* Added: Dashboard now leads with leads captured — change vs. the same point last cycle, a trend line, a minutes-health pill, an attention list, and a first-run checklist.
* Added: My AI Agent is one hub, with Knowledge as a shared section that powers every agent (search, filters, recommended sync mode, most-used sections).
* Added: "What your agent knows" — see the three sources your agent answers from (business identity, your synced website content, facts you add by hand), what is set, what is missing, and how it decides.
* Added: Conversations gain Lead and Channel columns and filters, tab counts, mark-all-read, and a detail view that opens with a click-to-copy lead card, previous/next navigation, and the page the visitor was on.
* Added: Usage & Billing shows leads first, with a burn-rate projection and a heads-up when the cycle will run short, a conversations/minutes chart toggle, and a shareable, print-ready report.
* Added: Settings gains an Account & Connection panel — connection status, copyable account ID, one-click connection test, and version info.
* Added: The Setup Wizard now learns your website on your site, not in your browser — reload, close the tab or quit, and your agent keeps learning.
* Added: Print / Download on Usage & Billing and any conversation produces a clean branded report.
* Changed: Widget & Button move to top tabs with five style presets and a brand-color fan-out; size and label stay out of Advanced, and Reset restores the stock look in one click.
* Changed: The Setup Wizard shows all four plans side by side (free trial first), makes the phone number optional, and explains what the generated Business Identity actually is.
* Changed: One vocabulary throughout — conversations and visitors — and every admin page now works on a phone.
* Fixed: The Usage screen and the shareable report could report different minutes for the same billing cycle. They now share one definition of the cycle and of minutes used, and the daily table adds up to the total above it.
* Fixed: The chat widget no longer appears on, or prints into, your shared usage and leads reports.
* Fixed: A shared or printed conversation now shows how it ended, matching the admin view.
* Fixed: Your voice agent can now give out your phone number when a visitor explicitly asks — as Settings has always promised. It still never volunteers it, and a booking request still captures the lead.
* Security: hardened an admin script against a blog topic or error message containing a quote character; a test-mode link can no longer mark a real conversation as a test; the "started on page" link is constrained to your own site.

= 1.33.17 - 2026-07-12 =
* Changed: Admin experience rebuilt around what owners actually do. The Dashboard now leads with leads captured (with change-vs-last-cycle and a trend line), a minutes-health pill, an attention list, real action buttons, and a first-run checklist.
* Changed: My AI Agent is now a single hub — Knowledge is a shared "Powers all your agents" section with search, filters, a recommended sync mode, and top matched sections; agents are reachable by deep link.
* Changed: Conversations gain Lead and Channel columns and filters, tab counts, mark-all-read, and a detail view that leads with a click-to-copy lead card plus previous/next navigation, Move to Trash, copy transcript, and source-page capture.
* Changed: Widget & Button settings move to top tabs (Fixed / Button / Analytics) with five style presets, brand-color fan-out and reset, a backdrop toggle, and an Advanced accordion grouped by intent.
* Added: Usage & Billing burn-rate metric with a "you'll run short" heads-up, a conversations⇆minutes chart toggle, and a shareable, print-ready usage report you can send via a secure link.
* Added: Settings now include an Account & Connection panel — connection status, copyable account ID, a one-click connection test, and version info.
* Changed: Blog Agent defaults to the Pipeline view with a clear Published / Ready-for-review / Failed lifecycle (failure reasons and one-click retry) and the next scheduled topic up front.
* Changed: Setup Wizard makes the phone number optional (international supported), leads with the free trial, scans your website in the background after the first step, and ends on a "meet your agent" screen with a test link.
* Added: Conversations started from a test link are flagged as tests and skip the notification email.

= 1.33.0 - 2026-07-09 =
* Added: Blog Agent internal-link variety — consecutive generated posts no longer reuse the same few internal pages; links rotate across your site's content and only appear where they fit naturally.
* Changed: Replacement blog topics now always append to the end of the Upcoming Topics list, keeping the visible order stable.
* Fixed: Topic suggestions no longer run dry mid-cycle — the queue refills promptly whenever it can't show a full slate.
* Fixed: Blog posts stuck on "Generating…" now time out to Failed after 30 minutes instead of hanging forever; a post that still arrives later completes normally.

= 1.32.0 - 2026-07-07 =
* Added: Blog Agent pull-delivery — finished posts now always arrive, even when your host's bot protection blocks incoming delivery. A background poller picks up parked posts within about 5 minutes.
* Added: Blog Agent topic reservoir — upcoming topics are planned as one strategic batch that covers all of your business's offerings (not just the most prominent one), with more variety in titles and angles. Skipping or generating swaps in the next topic instantly instead of after a long wait.
* Changed: Topic suggestions are now unmetered — the topic-credit counter and its monthly limits are gone for every plan. Post credits are unchanged.
* Fixed: Pull-delivered posts on sites without an SEO plugin no longer show raw schema code at the end of the post body.

= 1.31.0 - 2026-07-03 =
* Added: Report an Issue can include a secure conversation link — a pre-checked consent checkbox attaches an expiring (14-day) view link served directly from your own website so SiteStaffr support can see exactly what the AI did. Conversation content never leaves your site; uncheck the box to send the report without it.
* Added: Welcome email — completing the setup wizard sends a one-time "you're live" email with what to expect next and quick links to your dashboard, settings, and leads.
* Fixed: Privacy hardening — visitor contact details, transcripts, and AI summaries are no longer included in any data sent to SiteStaffr's servers for notifications or issue reports.
* Fixed: More reliable lead capture — final contact updates save on additional exit paths, with recovery for previously missed leads.
* Fixed: Cleaner lead data — AI-captured names are title-cased and phone numbers normalized to XXX-XXX-XXXX; existing leads are backfilled on upgrade.
* Fixed: Leads page can no longer be served stale by page caches (explicit no-cache contract, including LiteSpeed hosts).
* Fixed: Leads page Actions / Download-PDF button stays visible on desktop and tablet.
* Changed: Qualified Leads PDF prints the visitor's name above the date.

= 1.29.4 - 2026-06-25 =
* Added: Blog Agent now indexes your whole site — including custom post types (e.g. a clinic's procedures) — so topic suggestions are de-duplicated against, and can link to, all of your published content instead of just standard posts and pages. Fewer near-duplicate topics and smarter internal links on established sites.
* Added: Smarter topic strategy — the planner can now target broader high-demand educational and comparison questions in your field and funnel them to your real services, with a strict accuracy guardrail so it never claims you offer something you don't.
* Added: Skipping an upcoming topic now shows a "Skipping…" spinner while a fresh replacement is generated.

= 1.29.3 - 2026-06-24 =
* Fixed: Blog Agent Upcoming Topics now self-heal — if the list ever dropped below your plan's slate (e.g. after the rapid-skip glitch fixed in 1.29.2) it could stay stuck short for the rest of the cycle; it now tops back up to a full slate whenever it's short and you still have topic budget, while staying one-for-one and capped at your monthly limit.

= 1.29.2 - 2026-06-24 =
* Fixed: Blog Agent Upcoming Topics no longer collapse when you skip several topics quickly — skips now process one at a time, so the list stays full and each skip is replaced one-for-one.
* Fixed: View All Leads — the visitor's name now has a dark header on mobile cards, and "View Conversation" is a plain text link instead of a button.

= 1.29.1 - 2026-06-24 =
* Fixed: Blog Agent topic credits now count one-for-one — skipping a topic (or turning one into a post) replaces it with exactly one fresh suggestion, instead of re-filling the whole list and spending several credits at once. Your monthly topic ideas (3x your post limit) last as long as they should and stop cleanly at the limit until the next billing cycle.
* Fixed: View All Leads page — removed the highlighted left border on mobile lead cards; on phones the "View" link is now a full-width "View Conversation" button; Print / Download PDF now lays each lead out as a clean stacked block that fits the page instead of a wide table that ran off the right edge.

= 1.29.0 - 2026-06-24 =
* Added: Your Business Information now writes itself — click Generate Profile and SiteStaffr turns your synced website content into a polished, confident business description (not a hedged summary). It's one editable document: a highlighted Summary your AI receptionist uses on every conversation, plus a Detailed Profile your Blog Agent uses to write posts grounded in your business. The Business Information screen is redesigned into a cleaner two-column layout with full-width, character-counted editors.
* Added: Blog Agent topic credits are now managed on our servers (like post credits); sites we exempt show "Unlimited", and the Blog Agent page refreshes your post and topic budget the moment it loads.
* Changed: Better, more varied blog topic suggestions — grounded in live search research, genuinely different angles (no near-duplicates), proper Title Case, and no past-year references. Drafts table polish: the title reflects the post's current title after an edit, the Created column drops the year, and "Email Review Link" is now a compact envelope icon.
* Fixed: The public "View All Leads" page lays out cleanly on mobile (each lead becomes a labeled card) instead of overflowing the screen. Text chat no longer leaves a visitor on an endless typing indicator if a request stalls.
* Removed: The dev-only "Diagnose" button on the AI Knowledge page.

= 1.28.1 - 2026-06-19 =
* Fixed: Text chat now aborts a hung or stalled request after 30 seconds with a clear "please try again" message, instead of leaving the visitor staring at a typing indicator. Re-armed on each streamed chunk, so slow-but-alive responses are never cut off.

== Upgrade Notice ==

= 1.42.11 =
Business Profile now has one control: an "Update automatically" toggle and an "Update now" button, side by side, doing the same thing. The separate rewrite link, the checkbox and the Save button are gone — Settings saves as you change it. Updating asks before it replaces wording you have written, and with the toggle on it runs a few minutes after you publish or edit a page instead of on a fixed schedule. Recommended for all sites.

= 1.42.10 =
Adds one action — "Update what my agent knows" — that reads your new and updated pages, plus automatic daily indexing so the agent keeps up without anyone pressing anything. The Business Profile notice now points at the action that actually indexes, instead of the one that rewrote your profile and indexed nothing. Nothing rewrites your Summary or Detailed Profile unless you tick the new opt-in. Recommended for all sites.

= 1.41.0 =
Adds after-hours conversations and top pages to Usage & Billing, so you can see what share of conversations arrived while you were closed, how many were qualified leads, and which pages produce them. Both also appear in your shareable usage report. Also corrects the plan prices and voice minutes shown in wp-admin. Recommended for all sites.

= 1.39.1 =
Fixes chat answers showing broken link text such as "[Patient Images](#)" instead of a clickable link. Chat links now open in the same tab, and a visitor following one is recorded as "Visitor clicked a link" rather than "Visitor left". Recommended for all sites, especially any still on 1.38.x or earlier.

= 1.37.0 =
Adds a native Salesforce integration: connect your org once and qualified leads flow straight into Salesforce, with per-lead sync status and Retry. Also fixes a Blog Agent false "delivery failed" error and stops the voice AI talking over visitors who are dictating contact details. Recommended for all sites.

= 1.34.0 =
The admin is rebuilt around leads and answers: a leads-first Dashboard, a unified My AI Agent hub that shows exactly what your agent knows, richer Conversations, a shareable usage report, and a Setup Wizard that keeps learning your site even if you close the tab. Fixes a billing-cycle mismatch where the usage report and the Usage screen could show different minutes. Recommended for all sites.

= 1.33.17 =
Admin experience rebuilt around leads and answers: a leads-first Dashboard with burn-rate and attention list, a unified My AI Agent hub with shared Knowledge, richer Conversations with lead cards and source-page capture, tabbed Widget settings with presets, a shareable usage report, an Account & Connection panel, a clearer Blog Agent pipeline, and a friendlier Setup Wizard. Recommended for all sites.

= 1.33.0 =
Blog Agent polish: internal links rotate across your content instead of repeating the same pages, the topic queue never runs dry mid-cycle, and stuck generations recover automatically. Recommended for all sites using the Blog Agent.

= 1.32.0 =
Blog Agent reliability and quality: posts always arrive even behind host bot-protection (pull-delivery), upcoming topics are planned strategically across all your offerings with instant skips, and topic limits are gone for every plan. Recommended for all sites using the Blog Agent.

= 1.31.0 =
Privacy hardening (no conversation content or contact details sent to SiteStaffr servers), more reliable and cleaner lead capture, actionable issue reports via a secure expiring conversation link (with consent), and a welcome email on setup completion. Recommended for all sites.

= 1.29.4 =
Blog Agent now sees your whole site — including custom post types — for smarter, less-duplicative topic suggestions and internal links, plus a broader-but-accurate topic strategy. Recommended for all sites using the Blog Agent.

= 1.29.3 =
Fixes Blog Agent Upcoming Topics getting stuck showing fewer topics — the list now self-heals back to a full slate. Recommended for all sites on 1.29.x.

= 1.29.2 =
Fixes Blog Agent topics disappearing when you skip several quickly, plus small View All Leads styling tweaks. Recommended for all sites on 1.29.x.

= 1.29.1 =
Fixes Blog Agent topic-credit counting so credits drain one-for-one (no over-charge) and polishes the View All Leads page (cleaner mobile layout and a proper print/PDF). Recommended for all sites on 1.29.x.

= 1.29.0 =
Business Information can now generate itself: click Generate Profile to turn your synced website content into a polished business description your AI receptionist and Blog Agent both use. Blog topic credits are now server-managed (exempt sites show "Unlimited"). Recommended for all sites.

= 1.27.2 =
The Qualified Leads page now shows your full lead history instead of just the current billing cycle. Recommended for all sites on 1.27.x.

= 1.27.1 =
Fixes the Qualified Leads page to use your real billing cycle and reliably list leads already captured this cycle. Recommended for all sites on 1.27.0.

= 1.27.0 =
Adds a private Leads page and CSV export for the qualified leads your AI captures, linked from your notification emails. Recommended for all sites.

= 1.25.4 =
The AI Knowledge page now shows which synced pages have changed since their last sync and lets you re-sync them in one click. Recommended for all sites.

= 1.24.3 =
Cleans up an internal control word that could appear in saved voice transcripts. Recommended for all sites.

= 1.24.2 =
Fixes Blog Agent not appearing under My AI Agent. Recommended for all sites.

= 1.24.1 =
Blog post credits now reset on your billing renewal date and the Blog Agent page shows your real reset date. Safe to update.

= 1.24.0 =
Major new feature: the Blog Agent writes SEO blog posts for your site, with topic suggestions, scheduling, and plan-based monthly allowances. Safe to update.

= 1.23.12 =
Blog Agent Autopilot now runs fully on your own site with zero business data stored on SiteStaffr servers. Safe to update.

= 1.23.11 =
Blog Agent link-quality and FAQ spacing improvements for the Phase 1 test build. Safe to update.

= 1.23.10 =
Refreshed Blog Agent Phase 1 staging/dev build with a version bump so WordPress recognizes the newly updated zip. Safe to update.

= 1.23.6 =
New Google Tag Manager / Google Analytics 4 conversion tracking with a built-in setup guide on the Widget & Button settings page. Safe to update.

= 1.22.18 =
Knowledge privacy improvements and WordPress 7.0 compatibility. Safe to update.

= 1.18.0 =
New My AI Agent page with centralized voice settings, faster text chat, and improved knowledge search accuracy.

= 1.15.0 =
More accurate knowledge answers for both voice and text chat conversations.

= 1.7.0 =
Major feature: AI Knowledge page lets your agent answer questions using your actual website content.

= 1.0.0 =
First public release of SiteStaffr — AI voice and text agent for WordPress.
