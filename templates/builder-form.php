<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
?>
<div class="pcb-app alignfull" id="pcb-app">
	<div class="pcb-shell">
		<header class="pcb-header">
			<div>
				<p class="pcb-kicker">Compatible configurator</p>
				<h2>Build your PC</h2>
				<p>Start with a CPU. Other parts stay filtered to what fits. Add extra memory, storage, or graphics cards when the board still has room. Open a share link to tweak the same build.</p>
			</div>
			<div class="pcb-progress" aria-live="polite">
				<span id="pcb-progress-label">0 selected</span>
				<div class="pcb-progress-bar"><span id="pcb-progress-fill"></span></div>
			</div>
		</header>

		<div class="pcb-layout">
			<form class="pcb-form" id="pcb-form" novalidate>
				<div class="pcb-lines" id="pcb-lines"></div>
				<div class="pcb-actions">
					<button type="button" class="pcb-btn pcb-btn-secondary" id="pcb-reset">Reset form</button>
					<button type="button" class="pcb-btn" id="pcb-open-lead" hidden>Get shareable link</button>
				</div>
				<p class="pcb-status" id="pcb-status" role="status"></p>
			</form>

			<aside class="pcb-summary" id="pcb-summary">
				<h3>Your build</h3>
				<p class="pcb-summary-empty" id="pcb-summary-empty">Select a CPU to start.</p>
				<ul class="pcb-summary-list" id="pcb-summary-list"></ul>
			</aside>
		</div>

		<p class="pcb-attr">Part data from <a href="https://github.com/buildcores/buildcores-open-db" target="_blank" rel="noopener noreferrer">BuildCores OpenDB</a>, licensed under CC BY-NC-SA 4.0.</p>
	</div>

	<div class="pcb-modal" id="pcb-modal" hidden>
		<div class="pcb-modal-backdrop" data-pcb-close></div>
		<div class="pcb-modal-dialog" role="dialog" aria-modal="true" aria-labelledby="pcb-modal-title">
			<button type="button" class="pcb-modal-close" data-pcb-close aria-label="Close">×</button>

			<form class="pcb-lead" id="pcb-lead" novalidate>
				<h3 id="pcb-modal-title">Get your shareable build link</h3>
				<p>Name and phone are required. Email, city, and timeframe are optional.</p>
				<div class="pcb-lead-grid">
					<label>Name *
						<input type="text" name="name" id="pcb-name" required maxlength="100" autocomplete="name" />
					</label>
					<label>Phone *
						<input type="tel" name="phone" id="pcb-phone" required maxlength="20" autocomplete="tel" />
					</label>
					<label>Email
						<input type="email" name="email" id="pcb-email" maxlength="191" autocomplete="email" />
					</label>
					<label>City
						<input type="text" name="city" id="pcb-city" maxlength="100" autocomplete="address-level2" />
					</label>
					<label>How soon do you want to build it?
						<select name="timeframe" id="pcb-timeframe">
							<option value="">Select a timeframe</option>
							<option value="ASAP">ASAP</option>
							<option value="Within 1 week">Within 1 week</option>
							<option value="Within 1 month">Within 1 month</option>
							<option value="Flexible">Flexible</option>
						</select>
					</label>
				</div>
				<p class="pcb-modal-status" id="pcb-modal-status" role="status"></p>
				<button type="submit" class="pcb-btn" id="pcb-submit">Create shareable link</button>
			</form>

			<div class="pcb-result" id="pcb-result" hidden>
				<h3>Your build is ready</h3>
				<p>Share this link. Anyone with it can open the same form and tweak the build.</p>
				<div class="pcb-share-box">
					<a id="pcb-share-url" href="#"></a>
					<button type="button" class="pcb-btn pcb-btn-secondary" id="pcb-copy-link">Copy link</button>
				</div>
			</div>
		</div>
	</div>
</div>
