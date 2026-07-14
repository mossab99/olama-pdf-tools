<?php if (!defined('ABSPATH')) exit; ?>
<section class="settings-section drive-settings-card" id="drive-settings-card" aria-labelledby="drive-settings-title">
  <h2 id="drive-settings-title"><span class="dashicons dashicons-google"></span> <?php esc_html_e('Personal Google Drive','olama-pdf-tools'); ?></h2>
  <p><?php esc_html_e('Publish completed Split Books lesson PDFs and manifests to a private Olama Books folder in one personal Google Drive account. Files are never made public automatically.','olama-pdf-tools'); ?></p>
  <div id="drive-connection-status" class="drive-status" aria-live="polite"><?php esc_html_e('Checking connection…','olama-pdf-tools'); ?></div>
  <div class="drive-settings-grid">
    <label><?php esc_html_e('OAuth client ID','olama-pdf-tools'); ?><input type="text" id="drive-client-id" class="regular-text" autocomplete="off"></label>
    <label><?php esc_html_e('OAuth client secret','olama-pdf-tools'); ?><input type="password" id="drive-client-secret" class="regular-text" autocomplete="new-password" placeholder="<?php esc_attr_e('Leave blank to keep the configured secret','olama-pdf-tools'); ?>"></label>
    <label class="drive-callback-field"><?php esc_html_e('Authorized redirect URI','olama-pdf-tools'); ?><span><input type="text" id="drive-callback-uri" class="large-text code" readonly><button type="button" id="drive-copy-callback" class="button"><?php esc_html_e('Copy','olama-pdf-tools'); ?></button></span></label>
    <label><input type="checkbox" id="drive-auto-sync"> <?php esc_html_e('Automatically sync completed Split Books projects','olama-pdf-tools'); ?></label>
  </div>
  <p class="drive-actions"><button type="button" id="drive-save" class="button button-primary"><?php esc_html_e('Save credentials','olama-pdf-tools'); ?></button> <button type="button" id="drive-connect" class="button"><?php esc_html_e('Connect Google Drive','olama-pdf-tools'); ?></button> <button type="button" id="drive-test" class="button"><?php esc_html_e('Test connection','olama-pdf-tools'); ?></button> <button type="button" id="drive-disconnect" class="button-link-delete"><?php esc_html_e('Disconnect','olama-pdf-tools'); ?></button></p>
  <details><summary><?php esc_html_e('Google Cloud setup','olama-pdf-tools'); ?></summary><ol><li><?php esc_html_e('Create a Google Cloud project and enable Google Drive API.','olama-pdf-tools'); ?></li><li><?php esc_html_e('Configure an External OAuth consent screen and add your Gmail account as a test user when needed.','olama-pdf-tools'); ?></li><li><?php esc_html_e('Create a Web application OAuth client.','olama-pdf-tools'); ?></li><li><?php esc_html_e('Add the exact redirect URI shown above.','olama-pdf-tools'); ?></li><li><?php esc_html_e('Save the client ID and secret, then connect and approve access.','olama-pdf-tools'); ?></li></ol></details>
  <p class="description"><?php esc_html_e('Uploads count against the connected account storage quota. Disconnecting stops future synchronization but never deletes existing Drive files.','olama-pdf-tools'); ?></p>
  <h3><?php esc_html_e('Recent Drive synchronization','olama-pdf-tools'); ?></h3><div id="drive-history" aria-live="polite"></div>
</section>
