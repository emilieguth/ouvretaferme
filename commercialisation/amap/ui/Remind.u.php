<?php
namespace amap;

/**
 * La page où l'adhérent règle un rappel depuis le pied de son e-mail (G9-31, H7). Elle se lit sans
 * connexion, la clé signée de l'adresse tenant lieu de porte. Elle dit l'état du rappel et porte le
 * bouton qui l'éteint, ou celui qui le rallume : rien d'autre ne le règle côté adhérent. Elle n'écrit
 * rien, seuls les boutons postent, parce qu'une messagerie qui précharge les liens désinscrirait
 * l'adhérent à sa place.
 */
class RemindUi {

	public static function urlUnsubscribe(\structure\Structure $eStructureAmap, string $key): string {
		return '/amap/'.$eStructureAmap['id'].'/rappels/arreter?key='.urlencode($key);
	}

	/**
	 * Une souscription vide est une clé qui ne vaut plus : fausse, ou d'une personne qui a quitté la
	 * souscription. La page ne sépare pas les deux, et renvoie vers l'espace de l'adhérent.
	 */
	public function getUnsubscribe(\structure\Structure $eStructureAmap, Subscription $eSubscription, string $key): string {

		$h = '<h2>'.encode($eStructureAmap['name']).'</h2>';

		if($eSubscription->empty()) {

			$h .= '<div class="util-block-info">';
				$h .= '<p>'.s("Ce lien ne vaut plus.").'</p>';
				$h .= '<a href="'.HomeUi::url($eStructureAmap).'" class="btn btn-primary">'.s("Ouvrir mon espace").'</a>';
			$h .= '</div>';

			return $h;

		}

		$h .= '<div id="amap-remind-unsubscribe">';
			$h .= $this->getUnsubscribeState($eStructureAmap, $eSubscription, $key);
		$h .= '</div>';

		return $h;

	}

	public function getUnsubscribeState(\structure\Structure $eStructureAmap, Subscription $eSubscription, string $key): string {

		$property = $eSubscription['remindProperty'];

		$formula = s("{product} du contrat {contract}", ['product' => '<b>'.encode($eSubscription['product']['name']).'</b>', 'contract' => '<b>'.encode($eSubscription['contract']['name']).'</b>']);

		if($eSubscription[$property]) {

			$state = match($property) {
				'remindPayment' => s("Vous recevez par e-mail le rappel de ce qui reste à régler pour {value}.", $formula)
			};
			$action = '/amap/subscription:doUnsubscribe';
			$submit = s("Ne plus recevoir ces e-mails");

		} else {

			$state = match($property) {
				'remindPayment' => s("Vous ne recevez plus par e-mail le rappel de ce qui reste à régler pour {value}.", $formula)
			};
			$action = '/amap/subscription:doResubscribe';
			$submit = s("Recevoir de nouveau ces e-mails");

		}

		$form = new \util\FormUi();

		$h = $form->openAjax($action);

			$h .= $form->hidden('id', $eStructureAmap);
			$h .= $form->hidden('key', $key);

			$h .= '<p>'.$state.'</p>';
			$h .= '<p class="util-annotation">'.s("Vos autres produits ne changent pas.").'</p>';

			$h .= $form->submit($submit);

		$h .= $form->close();

		return $h;

	}

	/**
	 * L'e-mail de la distribution se règle par adhérent et non par souscription : il réunit tous ses
	 * producteurs, et l'arrêter l'arrête pour toute l'AMAP.
	 */
	public function getStop(\structure\Structure $eStructureAmap, bool $stopped, string $key): string {

		$h = '<h2>'.encode($eStructureAmap['name']).'</h2>';

		$h .= '<div id="amap-remind-stop">';
			$h .= $this->getStopState($eStructureAmap, $stopped, $key);
		$h .= '</div>';

		return $h;

	}

	public function getStopState(\structure\Structure $eStructureAmap, bool $stopped, string $key): string {

		if($stopped) {
			$state = s("Vous ne recevez plus l'e-mail de la distribution. Votre espace montre toujours ce qui vous attend à chaque distribution.");
			$action = '/amap/subscription:doResumeDistribution';
			$submit = s("Recevoir de nouveau cet e-mail");
		} else {
			$state = s("Vous recevez l'e-mail de la distribution, envoyé avant chaque distribution où un panier vous attend, ou où vous pouvez encore commander.");
			$action = '/amap/subscription:doStopDistribution';
			$submit = s("Ne plus recevoir cet e-mail");
		}

		$form = new \util\FormUi();

		$h = $form->openAjax($action);

			$h .= $form->hidden('id', $eStructureAmap);
			$h .= $form->hidden('key', $key);

			$h .= '<p>'.$state.'</p>';

			$h .= $form->submit($submit);

		$h .= $form->close();

		return $h;

	}

	public static function getSpaceId(): string {
		return 'amap-space-emails';
	}

	/**
	 * La tuile Mes e-mails de l'espace de l'adhérent : une ligne par e-mail que l'AMAP envoie et qu'il règle
	 * lui-même, chacune avec le bouton qui l'arrête ou le reprend, comme le lien de pied de cet e-mail. Les
	 * rappels éteints par l'AMAP n'ont pas de ligne, les messages du bureau en ont une dès que la fiche a
	 * une adresse (`$optIn` nul sinon). Le rappel de permanence ne se règle pas.
	 *
	 * La tuile se range parmi celles du tableau de bord (`HomeUi::getTiles()`), à leur forme : chaque ligne porte
	 * l'interrupteur du socle, qui poste l'état voulu (`TextUi::switch()`). Sans ligne, pas de tuile.
	 */
	public function getSpace(\structure\Structure $eStructureAmap, Configuration $eConfiguration, bool $stopped, \Collection $cSubscriptionRemind, ?bool $optIn): string {

		$rows = '';

		if($eConfiguration->hasFeature('remind') and $eConfiguration['remindDistributionDays'] !== NULL) {
			$rows .= $this->getSpaceRow($eStructureAmap, s("Avant chaque distribution"), $stopped === FALSE, 'doUpdateRemindDistribution', []);
		}

		if($eConfiguration->hasFeature('remind') and $eConfiguration['remindPaymentDays'] !== NULL) {

			foreach($cSubscriptionRemind as $eSubscription) {
				$rows .= $this->getSpaceRow($eStructureAmap, s("Reste à régler · {contract}", ['contract' => encode($eSubscription['contract']['name'])]), $eSubscription['remindPayment'], 'doUpdateRemindPayment', ['subscription' => $eSubscription['id']]);
			}

		}

		if($optIn !== NULL) {
			$rows .= $this->getSpaceRow($eStructureAmap, s("Messages du bureau"), $optIn, 'doUpdateOptIn', [], 'opt-in');
		}

		if($rows === '') {
			return '';
		}

		$h = '<div id="'.self::getSpaceId().'" class="util-tile">';
			$h .= '<h3 class="util-tile-title"><span class="util-icon util-icon-sm util-icon-round util-icon-amap">'.\Asset::icon('envelope').'</span>'.s("Mes e-mails").'</h3>';
			$h .= \main\DesignUi::getRows($rows);
		$h .= '</div>';

		return $h;

	}

	private function getSpaceRow(\structure\Structure $eStructureAmap, string $label, bool $receives, string $action, array $posts, string $field = 'remind'): string {

		$attributes = [
			'data-ajax' => '/amap/home:'.$action,
			'post-id' => $eStructureAmap['id'],
			'post-'.$field => $receives ? 0 : 1
		];

		foreach($posts as $name => $value) {
			$attributes['post-'.$name] = $value;
		}

		$cells = '<div>'.$label.'</div>';
		$cells .= '<div>'.\util\TextUi::switch($attributes, $receives, s("Oui"), s("Non")).'</div>';

		return \main\DesignUi::getRow('div', $cells);

	}

}
?>
