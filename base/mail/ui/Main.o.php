<?php
namespace mail;

class MainObserverUi {

	public static function getNewsletter(\user\User $eUser): string {

		$form = new \util\FormUi();

		$h = '<div id="newsletter-form" class="util-tile">';
			$h .= '<h2 class="util-tile-title"><span class="util-icon util-icon-sm util-icon-round util-icon-brand">'.\Asset::svg('main', 'svg/logo-otf.svg').'</span>'.s("L'infolettre de {siteName}").'</h2>';
			$h .= '<p>'.s("De temps en temps, ce qui se passe autour de {siteName}.").'</p>';
			$h .= $form->openAjax('/mail/contact:doNewsletter');
				$h .= $form->inputGroup(
					$form->dynamicField(new Contact(['email' => $eUser['email']]), 'email', function($d) {
						$d->attributes['placeholder'] = s("Votre email");
					}).
					$form->submit(s("M'inscrire"), ['class' => 'btn btn-primary', 'data-waiter' => s("Inscription en cours...")])
				);
			$h .= $form->close();
		$h .= '</div>';

		return $h;

	}

}
?>
