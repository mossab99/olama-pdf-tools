<?php
if ( ! defined( 'ABSPATH' ) ) exit;
$academic = ( new \Olama\PdfTools\Academic\OlamaAcademicProvider() )->isAvailable();
if ( ! $academic ) : ?>
<div class="olama-pdf-card warning-card" role="alert"><h3><?php esc_html_e( 'Olama Academic required', 'olama-pdf-tools' ); ?></h3><p><?php esc_html_e( 'Book Projects requires the Olama Academic curriculum module. Generic PDF jobs remain available.', 'olama-pdf-tools' ); ?></p></div>
<?php else : ?>
<div class="olama-pdf-card">
 <div class="book-list-header"><div><h3><?php esc_html_e( 'Book Projects', 'olama-pdf-tools' ); ?></h3><p><?php esc_html_e( 'Persistent curriculum mappings and their latest processing result.', 'olama-pdf-tools' ); ?></p></div><button id="book-new-project" type="button" class="button button-primary"><?php esc_html_e( 'New book project', 'olama-pdf-tools' ); ?></button></div>
 <div class="book-project-filters" aria-label="<?php esc_attr_e( 'Book project filters', 'olama-pdf-tools' ); ?>">
  <label><span class="screen-reader-text"><?php esc_html_e( 'Search projects', 'olama-pdf-tools' ); ?></span><input id="book-project-search" type="search" placeholder="<?php esc_attr_e( 'Search projects', 'olama-pdf-tools' ); ?>"></label>
  <label><span class="screen-reader-text"><?php esc_html_e( 'Academic year', 'olama-pdf-tools' ); ?></span><select id="book-filter-year"><option value=""><?php esc_html_e( 'All years', 'olama-pdf-tools' ); ?></option></select></label>
  <label><span class="screen-reader-text"><?php esc_html_e( 'Semester', 'olama-pdf-tools' ); ?></span><select id="book-filter-semester" disabled><option value=""><?php esc_html_e( 'All semesters', 'olama-pdf-tools' ); ?></option></select></label>
  <label><span class="screen-reader-text"><?php esc_html_e( 'Grade', 'olama-pdf-tools' ); ?></span><select id="book-filter-grade"><option value=""><?php esc_html_e( 'All grades', 'olama-pdf-tools' ); ?></option></select></label>
  <label><span class="screen-reader-text"><?php esc_html_e( 'Subject', 'olama-pdf-tools' ); ?></span><select id="book-filter-subject" disabled><option value=""><?php esc_html_e( 'All subjects', 'olama-pdf-tools' ); ?></option></select></label>
  <label><span class="screen-reader-text"><?php esc_html_e( 'Status', 'olama-pdf-tools' ); ?></span><select id="book-project-status"><option value=""><?php esc_html_e( 'All statuses', 'olama-pdf-tools' ); ?></option><?php foreach ( [ 'draft','mapping_in_progress','ready','queued','processing','completed','completed_with_warnings','failed','archived' ] as $status ) : ?><option value="<?php echo esc_attr( $status ); ?>"><?php echo esc_html( ucwords( str_replace( '_', ' ', $status ) ) ); ?></option><?php endforeach; ?></select></label>
  <?php if ( current_user_can( 'manage_options' ) ) : ?><label class="checkbox-label"><input id="book-filter-all-users" type="checkbox"> <?php esc_html_e( 'All users', 'olama-pdf-tools' ); ?></label><?php endif; ?>
  <button id="book-project-filter" type="button" class="button"><?php esc_html_e( 'Filter', 'olama-pdf-tools' ); ?></button>
 </div>
 <div class="book-project-table-wrap"><table class="widefat striped"><thead><tr><th><?php esc_html_e( 'Created', 'olama-pdf-tools' ); ?></th><th><?php esc_html_e( 'Project', 'olama-pdf-tools' ); ?></th><th><?php esc_html_e( 'Academic context', 'olama-pdf-tools' ); ?></th><th><?php esc_html_e( 'Edition', 'olama-pdf-tools' ); ?></th><th><?php esc_html_e( 'Pages', 'olama-pdf-tools' ); ?></th><th><?php esc_html_e( 'Mapping', 'olama-pdf-tools' ); ?></th><th><?php esc_html_e( 'Status / latest result', 'olama-pdf-tools' ); ?></th><th><?php esc_html_e( 'Updated', 'olama-pdf-tools' ); ?></th><th><?php esc_html_e( 'Actions', 'olama-pdf-tools' ); ?></th></tr></thead><tbody id="book-project-rows"><tr><td colspan="9"><?php esc_html_e( 'Loading projects...', 'olama-pdf-tools' ); ?></td></tr></tbody></table></div>
 <div class="book-pagination"><button id="book-project-prev" type="button" class="button" disabled><?php esc_html_e( 'Previous', 'olama-pdf-tools' ); ?></button><span id="book-project-page" aria-live="polite"></span><button id="book-project-next" type="button" class="button" disabled><?php esc_html_e( 'Next', 'olama-pdf-tools' ); ?></button></div>
</div>
<?php endif; ?>
