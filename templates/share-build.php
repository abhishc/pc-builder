<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
?>
<div class="pcb-app pcb-share">
	<?php if ( empty( $build ) ) : ?>
		<h2>Build not found</h2>
		<p>This share link is invalid or the build is no longer available.</p>
	<?php else : ?>
		<h2>Shared PC build</h2>
		<p>Saved on <?php echo esc_html( $build['created_at'] ); ?></p>
		<ul class="pcb-share-list">
			<?php foreach ( PCB_Compat::categories() as $category => $label ) : ?>
				<?php if ( empty( $build['parts'][ $category ] ) ) { continue; } ?>
				<li>
					<strong><?php echo esc_html( $label ); ?>:</strong>
					<?php echo esc_html( $build['parts'][ $category ]['name'] ); ?>
					<?php if ( ! empty( $build['parts'][ $category ]['summary'] ) ) : ?>
						<span><?php echo esc_html( $build['parts'][ $category ]['summary'] ); ?></span>
					<?php endif; ?>
				</li>
			<?php endforeach; ?>
		</ul>
		<p>Share URL: <a href="<?php echo esc_url( $build['url'] ); ?>"><?php echo esc_html( $build['url'] ); ?></a></p>
		<p class="pcb-attr">Part data from <a href="https://github.com/buildcores/buildcores-open-db" target="_blank" rel="noopener noreferrer">BuildCores OpenDB</a>, licensed under CC BY-NC-SA 4.0.</p>
	<?php endif; ?>
</div>
