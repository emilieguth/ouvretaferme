<?php
namespace amap;

/**
 * Le cadre d'une AMAP vue de la structure qui la livre : son logo, son nom, le menu des autres AMAP
 * et les onglets de ses écrans.
 *
 * La forme est celle de l'administration d'une boutique (`shop\HeaderUi::getShop()`) : une AMAP à la
 * fois (A-7 bis), le nom en titre, les autres derrière le disque des pages voisines.
 */
class HeaderUi {

	/**
	 * `$screen` est l'onglet ouvert, dont la pastille d'aide mène à la leçon (`HelpUi::SCREENS`).
	 */
	public static function getAmap(\structure\Structure $eStructureProducer, Producer $eProducerCurrent, \Collection $cProducer, bool $canCreateAmap, string $screen = '', bool $help = FALSE): string {

		$eStructureAmap = $eProducerCurrent['amap'];

		$logo = \structure\StructureUi::getLogo($eStructureAmap, '3rem');

		return \main\DesignUi::getPageHeader(
			encode($eStructureAmap['name']),
			logo: $logo,
			tools: ($screen === '') ? '' : HelpUi::getButton($screen, $help),
			pages: new \main\DesignUi()->getPages(self::getPages($eStructureProducer, $eProducerCurrent, $cProducer, $canCreateAmap), html: TRUE)
		);

	}

	/**
	 * La barre des écrans d'une AMAP, vue de la structure productrice. Elle vit dans l'en-tête et non
	 * dans chaque écran : le titre est le même partout, et une barre écrite deux fois dérive.
	 *
	 * Un rôle `selling` lit tout ce que sa structure vend sur une AMAP, contrats compris, sans en
	 * ouvrir, en publier ni en modifier aucun (Q11, tranchée par l'utilisateur le 23/09).
	 *
	 * La barre n'a donc pas de garde propre : son public est celui des routes qu'elle ouvre, toutes en
	 * `canSelling()`. Gardée plus haut qu'elles, elle cacherait un écran que le produit sert quand
	 * même, et le lecteur n'y reviendrait que par une adresse tapée.
	 *
	 * L'onglet Règlements paraît quel que soit le mode de règlement des contrats : il dit ce que les
	 * adhérents doivent encore (G11-03), à la distribution comme sur facture, en échéances ou par la
	 * cagnotte. Il ne porte pas de compteur : ce nombre ne se tient juste qu'au prix du calcul complet
	 * du reste dû, qui coûterait chaque écran de la barre, et seul l'écran Règlements le fait.
	 */
	public static function getAmapTabs(\structure\Structure $eStructureProducer, Producer $eProducer, string $selected): string {

		$tabs = [
			['', ListUi::urlAmap($eStructureProducer, $eProducer), s("Distributions"), ''],
			['contract', ContractUi::url($eStructureProducer, $eProducer), s("Contrats"), ' '.ContractUi::getCurrentCounter($eProducer)],
			['payment', SubscriptionPaymentUi::url($eStructureProducer, $eProducer), s("Règlements"), ''],
			['delivery', ProducerUi::urlDelivery($eStructureProducer, $eProducer), s("Paramétrage"), '']
		];

		// Quatre onglets ne tiennent pas sur un téléphone, où la rangée défile sur une ligne. À partir de
		// 768 px, elle se replie quand elle déborde, et l'onglet replié ne coupe que ce que porte
		// `tab-item-name`, le compteur restant visible.
		$h = '';

		foreach($tabs as [$value, $url, $name, $counter]) {
			$h .= '<a href="'.$url.'" class="tab-item '.($selected === $value ? 'selected' : '').'">';
				$h .= '<span class="tab-item-name">'.$name.'</span>'.$counter;
			$h .= '</a>';
		}

		return \main\DesignUi::getPageTabs($h, attributes: ['id' => self::getAmapTabsId()], fold: TRUE);

	}

	public static function getAmapTabsId(): string {
		return 'amap-tabs';
	}

	/**
	 * Le menu des AMAP que la structure livre. Il paraît même pour une seule AMAP, comme celui des
	 * boutiques : il porte aussi « Rejoindre une AMAP » et « Créer une AMAP », et « Toutes les AMAP »
	 * dès qu'il y en a plusieurs. La création est le parcours de `/demarrer/amap`, sous son titre, et
	 * la structure qu'on lui passe est celle qui n'existe pas encore. Elle ne paraît qu'à qui le
	 * parcours accepte (`User::acceptCreateAmap()`), comme sur la page du compte.
	 */
	protected static function getPages(\structure\Structure $eStructureProducer, Producer $eProducerCurrent, \Collection $cProducer, bool $canCreateAmap): array {

		$pages = [
			['title' => s("Les AMAP que vous livrez")]
		];

		foreach($cProducer as $eProducer) {

			$pages[] = [
				'url' => ListUi::urlAmap($eStructureProducer, $eProducer),
				'label' => encode($eProducer['amap']['name']),
				'selected' => ($eProducer->is($eProducerCurrent))
			];

		}

		// Avec une seule AMAP, la liste redirige vers elle (`page/index.p.php`) : le lien ramènerait
		// à l'écran où l'on se trouve déjà.
		if($cProducer->count() > 1) {
			$pages[] = NULL;
			$pages[] = [
				'url' => ListUi::url($eStructureProducer),
				'label' => s("Toutes les AMAP"),
				'selected' => FALSE
			];
		}

		$pages[] = NULL;
		$pages[] = [
			'url' => ListUi::urlJoin($eStructureProducer),
			'label' => s("Rejoindre une AMAP"),
			'selected' => FALSE
		];
		if($canCreateAmap) {
			$pages[] = [
				'url' => '/demarrer/amap',
				'label' => new \structure\StructureAmapUi()->getCreateTitle(new \structure\Structure()),
				'selected' => FALSE
			];
		}

		return $pages;

	}

	public static function urlLeave(Producer $eProducer): string {
		return '/amap/producer:leave?id='.$eProducer['id'];
	}

	/**
	 * Quitter une AMAP, vu de la structure productrice.
	 *
	 * Même panneau que le retrait par le bureau (`main\DesignUi::getDeletePanel()`) et même
	 * transition, parce que c'est le même fait : cette structure ne livre plus cette AMAP. Seule la
	 * note change, et elle dit ce que la structure ne peut pas faire : revenir d'elle-même.
	 */
	public static function leave(\structure\Structure $eStructureProducer, Producer $eProducer, \structure\Member $eMember = new \structure\Member(), int $referents = 0, int $holds = 0, ?string $holdsFrom = NULL, int $subscriptions = 0, bool $notifies = FALSE): \Panel {

		$eProducer->expects(['deliveringUntil']);

		$name = encode($eProducer['amap']['name']);

		// Même ligne que le retrait par le bureau (`ProducerUi::archive()`), sur les mêmes conditions.
		$goes = [
			($subscriptions === 0 or $eProducer['deliveringUntil'] === NULL)
				? s("Vous passerez parmi les anciens producteurs de {name}.", ['name' => $name])
				: p("Vous passerez parmi les anciens producteurs après le {date}, à la fin de votre souscription en cours.", "Vous passerez parmi les anciens producteurs après le {date}, à la fin de vos souscriptions en cours.", $subscriptions, ['date' => \util\DateUi::numeric($eProducer['deliveringUntil'])])
		];

		if($referents > 0) {
			$goes[] = p("{value} référent n'aura plus de producteur à suivre.", "{value} référents n'auront plus de producteur à suivre.", $referents);
		}

		if($holds > 0) {
			$goes[] = p("Vous ne livrerez pas la distribution du {date}, où aucune souscription ne vous attend.", "Vous ne livrerez pas les {value} distributions où aucune souscription ne vous attend, à partir du {date}.", $holds, ['date' => \util\DateUi::numeric($holdsFrom)]);
		}

		// La structure qui part garde toutes ses souscriptions (`ProducerLib::archive()`) et les livre
		// jusqu'à leur fin. La phrase sur la liste du bureau les compte déjà, avec le moment où la
		// structure la quitte : le panneau ne les redit pas ici.
		$stays = [s("Votre compte n'est pas touché.")];

		if($eMember->notEmpty()) {

			$user = $eMember['user']->getName();

			if($eMember['leaving']) {
				$goes[] = $eMember['isSelf'] ? s("Vous ne serez plus membre de l'AMAP.") : s("{user} ne sera plus membre de l'AMAP.", ['user' => $user]);
			} else {
				$stays[] = $eMember['isSelf'] ? s("Vous restez membre de l'AMAP.") : s("{user} reste membre de l'AMAP.", ['user' => $user]);
			}

		}

		return \main\DesignUi::getDeletePanel(
			'panel-producer-leave',
			s("Quitter cette AMAP"),
			encode($eStructureProducer['name']),
			$goes,
			$stays,
			s("Pour revenir, il faudra que l'AMAP vous réactive ou vous invite de nouveau."),
			'<a data-ajax="/amap/producer:doArchive" post-id="'.$eProducer['id'].'" post-origin="amap" class="btn btn-danger">'.s("Quitter cette AMAP").'</a>',
			// L'e-mail n'est pas une perte : il se dit sous le bloc, hors de sa teinte (`ProducerLib::leave()`).
			// `fields` est la seule place sous le bloc, et le geste reste dans `action` : il n'y a rien à choisir.
			fields: $notifies ? '<p class="util-helper mt-2">'.s("Le bureau de {amap} reçoit un e-mail.", ['amap' => $name]).'</p>' : '',
			// L'AMAP peut réactiver le producteur (`ProducerLib::restore()`) : le départ ne se dit pas définitif.
			reversible: TRUE
		);

	}

}
?>
