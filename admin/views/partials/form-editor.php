<?php
/**
 * The Guided Form editor.
 *
 * ⚠️ RENDERED ONCE. Its element ids are fixed, so a second copy on the same page would give
 * every control a duplicate id. It is moved between hosts with detach() — the open card on the
 * Form tab, or the modal opened from a button — exactly as the button editor is moved into
 * whichever card is open.
 *
 * @package    SiteStaffr
 * @subpackage SiteStaffr/admin/views/partials
 */

if ( ! defined( 'WPINC' ) ) {
	die;
}

// One form in two languages (#701, mockup 4): the switch is offered only when the site's main
// language is one SiteStaffr carries; any other language keeps this screen exactly as it was.
$sitestaffr_form_lang = class_exists( 'SiteStaffr_Page_Language' ) ? SiteStaffr_Page_Language::form_editor_data() : array();
?>
							<div id="sitestaffr-form-editor" hidden>
								<?php include SITESTAFFR_PLUGIN_DIR . 'admin/views/partials/form-on-page.php'; ?>
								<?php if ( $sitestaffr_form_lang ) : ?>
								<div class="sitestaffr-form-langrow" id="sitestaffr-form-langrow">
									<span class="sitestaffr-form-langrow__label" id="sitestaffr-form-lang-label"><?php esc_html_e( 'Questions in', 'sitestaffr' ); ?></span>
									<div>
										<div class="sitestaffr-ws-seg" role="group" aria-labelledby="sitestaffr-form-lang-label" id="sitestaffr-form-lang">
											<button type="button" data-form-lang="" aria-pressed="true">
												<?php echo esc_html( $sitestaffr_form_lang['names'][ $sitestaffr_form_lang['main'] ] ); ?>
												<small><?php esc_html_e( '(main)', 'sitestaffr' ); ?></small>
											</button>
											<?php foreach ( $sitestaffr_form_lang['others'] as $sitestaffr_form_other ) : ?>
											<button type="button" lang="<?php echo esc_attr( $sitestaffr_form_other ); ?>" data-form-lang="<?php echo esc_attr( $sitestaffr_form_other ); ?>" aria-pressed="false">
												<?php echo esc_html( $sitestaffr_form_lang['names'][ $sitestaffr_form_other ] ); ?>
											</button>
											<?php endforeach; ?>
										</div>
										<p class="description"><?php 1 === count( $sitestaffr_form_lang['others'] ) ? esc_html_e( 'One form for both languages. Visitors see the language of the page they are on, and every answer arrives in the same lead list.', 'sitestaffr' ) : esc_html_e( 'One form for every language. Visitors see the language of the page they are on, and every answer arrives in the same lead list.', 'sitestaffr' ); ?></p>
									</div>
								</div>
								<?php endif; ?>
								<div class="sitestaffr-ws-ci-head sitestaffr-form-questions-head">
									<h4>
										<?php esc_html_e( 'Questions', 'sitestaffr' ); ?>
										<span class="sitestaffr-ci-count-badge" id="sitestaffr-btn-cf-count">0</span>
									</h4>
									<button type="button" class="button button-secondary" id="sitestaffr-btn-cf-add">
										<span class="dashicons dashicons-plus-alt2" aria-hidden="true"></span>
										<?php esc_html_e( 'Add Question', 'sitestaffr' ); ?>
									</button>
								</div>

								<div id="sitestaffr-btn-cf-form" class="sitestaffr-ci-form" style="display:none;">
									<div class="sitestaffr-ws-cf-inputs">
										<?php
										// The TYPE comes first, because it decides everything else — how the
										// agent asks, whether voice reads the answer back, how the card renders
										// it, what the recap calls it. Picking "Email" IS the configuration.
										?>
										<div class="sitestaffr-ws-field sitestaffr-ws-field--compact">
											<label for="sitestaffr-btn-cf-type"><?php esc_html_e( 'Ask for', 'sitestaffr' ); ?></label>
											<select id="sitestaffr-btn-cf-type"></select>
											<p class="description" id="sitestaffr-btn-cf-type-hint" hidden></p>
										</div>
										<div class="sitestaffr-ws-field">
											<label for="sitestaffr-btn-cf-label" id="sitestaffr-btn-cf-label-text"><?php esc_html_e( 'Call it', 'sitestaffr' ); ?></label>
											<input type="text" id="sitestaffr-btn-cf-label" maxlength="60" />
										</div>
										<div class="sitestaffr-ws-field sitestaffr-ws-field--check">
											<label for="sitestaffr-btn-cf-required">
												<input type="checkbox" id="sitestaffr-btn-cf-required" checked />
												<?php esc_html_e( 'Required', 'sitestaffr' ); ?>
											</label>
										</div>
									</div>

									<div class="sitestaffr-ws-cf-inputs" id="sitestaffr-cf-options-row" hidden>
										<div class="sitestaffr-ws-field">
											<label for="sitestaffr-btn-cf-options" id="sitestaffr-btn-cf-options-text"><?php esc_html_e( 'Options, one per line', 'sitestaffr' ); ?></label>
											<textarea id="sitestaffr-btn-cf-options" rows="4"></textarea>
											<p class="description"><?php esc_html_e( 'Up to 60. With 6 or fewer, the agent names them and the card shows them. With more (like US states), the agent asks without reading the list and matches the answer to it.', 'sitestaffr' ); ?></p>
											<p class="description">
												<?php esc_html_e( 'The agent offers only these and can never invent another.', 'sitestaffr' ); ?>
											</p>
										</div>
									</div>

									<?php
									// Mario, 2026-09-24: "do we have an option for Name, First Name, Last Name, or
									// Full Name?" The wording already follows the label (SiteStaffr_Form_Fields
									// derives the question from a renamed label), so this only sets the label for
									// the owner. The key stays `name`, so lead emails and integrations are unchanged.
									?>
									<div class="sitestaffr-ws-cf-inputs" id="sitestaffr-cf-name-row" hidden>
										<div class="sitestaffr-ws-field sitestaffr-ws-field--compact">
											<label for="sitestaffr-btn-cf-name-ask"><?php esc_html_e( 'Which name', 'sitestaffr' ); ?></label>
											<select id="sitestaffr-btn-cf-name-ask">
												<option value="<?php echo esc_attr__( 'Name', 'sitestaffr' ); ?>"><?php esc_html_e( 'Name', 'sitestaffr' ); ?></option>
												<option value="<?php echo esc_attr__( 'First name', 'sitestaffr' ); ?>"><?php esc_html_e( 'First name', 'sitestaffr' ); ?></option>
												<option value="<?php echo esc_attr__( 'Full name', 'sitestaffr' ); ?>"><?php esc_html_e( 'Full name', 'sitestaffr' ); ?></option>
											</select>
											<p class="description">
												<?php esc_html_e( 'The agent asks for exactly this, and it is what the form shows.', 'sitestaffr' ); ?>
											</p>
										</div>
									</div>

									<div class="sitestaffr-ws-cf-inputs" id="sitestaffr-cf-scope-row" hidden>
										<div class="sitestaffr-ws-field sitestaffr-ws-field--check">
											<label for="sitestaffr-btn-cf-scope">
												<input type="checkbox" id="sitestaffr-btn-cf-scope" />
												<?php esc_html_e( 'City is enough, no street or ZIP code', 'sitestaffr' ); ?>
											</label>
										</div>
									</div>

									<?php
									// The storage key. Advanced by definition: it is what a captured answer
									// is filed under and what a report column is named, and the type supplies
									// a sensible one. Only an owner integrating with something else cares.
									?>
									<details class="sitestaffr-ws-advanced sitestaffr-cf-key-advanced">
										<summary><?php esc_html_e( 'Saved as', 'sitestaffr' ); ?></summary>
										<div class="sitestaffr-ws-advanced-body">
											<div class="sitestaffr-ws-field sitestaffr-ws-field--compact">
												<input type="text" id="sitestaffr-btn-cf-key" maxlength="32" />
												<p class="description">
													<?php esc_html_e( 'The name this answer is stored under. Change it only if something else reads your leads.', 'sitestaffr' ); ?>
												</p>
											</div>
										</div>
									</details>

									<div class="sitestaffr-ci-form-footer">
										<span class="sitestaffr-ci-char-count sitestaffr-ws-cf-key-hint"></span>
										<div class="sitestaffr-ci-form-actions">
											<button type="button" class="button" id="sitestaffr-btn-cf-cancel"><?php esc_html_e( 'Cancel', 'sitestaffr' ); ?></button>
											<button type="button" class="button button-primary" id="sitestaffr-btn-cf-save" disabled><?php esc_html_e( 'Save', 'sitestaffr' ); ?></button>
										</div>
									</div>
									<input type="hidden" id="sitestaffr-btn-cf-edit-key" value="" />
								</div>

								<div id="sitestaffr-btn-cf-list"></div>

								<?php
								// A live preview of the automatic opening line, because it is built from the
								// first question's type and an owner otherwise has no way to know it exists —
								// which makes it the most likely reason someone opens the wording section and
								// writes one by hand.
								?>
								<p class="description sitestaffr-form-greeting-preview" id="sitestaffr-form-greeting-preview"></p>

								<?php
								// ⚠️ EVERYTHING BELOW IS OPTIONAL AND HAS A WORKING DEFAULT, so it starts
								// closed. A control on screen is a claim that a normal setup has to touch it,
								// and five open text boxes turned "pick your questions" into a config screen.
								?>
								<details class="sitestaffr-ws-advanced sitestaffr-form-wording">
									<summary>
										<span class="dashicons dashicons-edit" aria-hidden="true"></span>
										<?php esc_html_e( 'Wording and behavior', 'sitestaffr' ); ?>
										<span class="sitestaffr-ws-advanced-hint">
											<?php
											if ( $sitestaffr_form_lang ) {
												echo esc_html(
													1 === count( $sitestaffr_form_lang['others'] )
														? sprintf(
															/* translators: 1: the main language, 2: the second language, e.g. "English" and "Español". */
															__( 'optional · %1$s and %2$s', 'sitestaffr' ),
															$sitestaffr_form_lang['names'][ $sitestaffr_form_lang['main'] ],
															$sitestaffr_form_lang['names'][ $sitestaffr_form_lang['second'] ]
														)
														: sprintf(
															/* translators: %d: how many languages the form is in, 3 or more */
															__( 'optional · %d languages', 'sitestaffr' ),
															1 + count( $sitestaffr_form_lang['others'] )
														)
												);
											} else {
												esc_html_e( 'optional', 'sitestaffr' );
											}
											?>
										</span>
									</summary>
									<div class="sitestaffr-ws-advanced-body">

										<div class="sitestaffr-ws-field">
											<label for="sitestaffr-form-name"><?php esc_html_e( 'Form name', 'sitestaffr' ); ?></label>
											<input type="text" id="sitestaffr-form-name" maxlength="80"
												placeholder="<?php esc_attr_e( 'Book a consultation', 'sitestaffr' ); ?>" />
											<?php
											// Instruction #1, deleted. The onboarding button's first instruction
											// retyped the whole declared field list as prose, after the order had
											// already been stored on the record.
											?>
											<p class="description">
												<?php esc_html_e( 'The agent is told this is the job. You do not need to describe it anywhere else.', 'sitestaffr' ); ?>
											</p>
										</div>

										<div class="sitestaffr-ws-field">
											<label for="sitestaffr-form-offtopic"><?php esc_html_e( 'If the visitor asks something else', 'sitestaffr' ); ?></label>
											<select id="sitestaffr-form-offtopic"></select>
										</div>

										<div class="sitestaffr-ws-field">
											<label for="sitestaffr-form-greeting"><?php esc_html_e( 'Opening message', 'sitestaffr' ); ?></label>
											<input type="text" id="sitestaffr-form-greeting" maxlength="200" />
											<p class="description">
												<?php esc_html_e( 'Leave empty and the agent opens by asking the first question, which is usually what you want.', 'sitestaffr' ); ?>
											</p>
										</div>

										<div class="sitestaffr-ws-field">
											<label for="sitestaffr-form-card-heading"><?php esc_html_e( 'Heading on the details card', 'sitestaffr' ); ?></label>
											<input type="text" id="sitestaffr-form-card-heading" maxlength="60"
												placeholder="<?php esc_attr_e( 'Your details', 'sitestaffr' ); ?>" />
										</div>

										<div class="sitestaffr-ws-field" id="sitestaffr-form-button-text-row" hidden>
											<label for="sitestaffr-form-button-text"><?php esc_html_e( 'Send button text', 'sitestaffr' ); ?></label>
											<input type="text" id="sitestaffr-form-button-text" maxlength="30" />
										</div>

										<div class="sitestaffr-ws-cf-inputs">
											<div class="sitestaffr-ws-field">
												<label for="sitestaffr-form-done-title"><?php esc_html_e( 'Thank-you heading', 'sitestaffr' ); ?></label>
												<input type="text" id="sitestaffr-form-done-title" maxlength="60"
													placeholder="<?php esc_attr_e( "You're all set", 'sitestaffr' ); ?>" />
											</div>
											<div class="sitestaffr-ws-field">
												<label for="sitestaffr-form-done-message"><?php esc_html_e( 'Thank-you message', 'sitestaffr' ); ?></label>
												<input type="text" id="sitestaffr-form-done-message" maxlength="200"
													placeholder="<?php esc_attr_e( "Thanks, we've got your details and someone will be in touch soon.", 'sitestaffr' ); ?>" />
												<?php
												// ⚠️ The DEFAULT here may never mention SiteStaffr. It used to read
												// "Our team will reach out soon to get your voice agent live" in
												// every customer's widget — a dental patient finishing an
												// appointment request was told about their voice agent going live.
												?>
											</div>
										</div>
										<p class="description"><?php esc_html_e( 'Shown when the form is done, in a chat or on a page. Was "Finish screen".', 'sitestaffr' ); ?></p>

										<div class="sitestaffr-ws-field">
											<label for="sitestaffr-form-notify">
												<?php esc_html_e( 'Email new leads to', 'sitestaffr' ); ?>
												<span class="sitestaffr-ws-new-badge"><?php esc_html_e( 'New', 'sitestaffr' ); ?></span>
											</label>
											<input type="text" id="sitestaffr-form-notify" maxlength="300" autocomplete="off"
												placeholder="<?php esc_attr_e( 'intake@example.com', 'sitestaffr' ); ?>" />
											<p class="description"><?php esc_html_e( 'Leave empty to use the address in Settings.', 'sitestaffr' ); ?> <?php esc_html_e( 'Up to 3 addresses, separated by commas. Used for leads from this form, in a chat or on a page.', 'sitestaffr' ); ?></p>
											<p class="description sitestaffr-form-notify-note" id="sitestaffr-form-notify-note" role="status" hidden></p>
										</div>
									</div>
								</details>
							</div>
