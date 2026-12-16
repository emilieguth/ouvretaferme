<?php
namespace shop;

/**
 * La mise en route d'une boutique (lot 13) : le parcours **est** la création. Il remplace le panneau
 * « Nouvelle boutique » et son aiguillage, et pose en un seul envoi la boutique et sa première
 * livraison (`/shop/:doStart`). Rien ne s'écrit avant « Ouvrir ma boutique ».
 *
 * Planche validée le 24/09/2026 (« do code »), lot 13 du chantier commercialisation. Le composant
 * est `onboarding` (`main/onboarding.css`), l'analogue suivi `structure\CommunityStartUi` pour la
 * barre.
 *
 * ⚠️ **Le nombre d'étapes dépend du type de la structure**, jamais d'un choix : `shared` se lit sur
 * le type (`Shop::acceptCreateShared()`, `acceptCreateNotShared()`). Un producteur a quatre étapes,
 * dont la première lui propose de monter plutôt un groupement ; un groupement ou une AMAP n'en a que
 * trois, sa boutique étant collective d'office. L'étape des livraisons suit `hasPoint`. Tout se
 * dérive de `getStepSlugs()`.
 */
class StartUi {

	public function __construct() {

		\Asset::css('main', 'onboarding.css');
		\Asset::js('main', 'onboarding.js');
		\Asset::js('shop', 'start.js');

	}

	public function get(Shop $eShop): string {

		$eShop->expects(['structure', 'shared', 'eDate']);

		$eStructure = $eShop['structure'];
		$eDate = $eShop['eDate'];

		if($eShop['shared'] === FALSE) {

			$eShop->merge([
				'name' => s("Boutique de {value}", $eStructure['name']),
				'fqn' => $eStructure['id'].'-'.toFqn($eStructure['name']),
			]);

		}

		$slugs = self::getStepSlugs($eShop);

		$form = new \util\FormUi(['columns' => 1]);

		$h = '<div id="shop-start" class="onboarding" data-step="1" onrender="ShopStart.start(this)">';

			// `novalidate` : un champ requis d'une étape masquée bloquerait l'envoi sans que le
			// navigateur puisse montrer sa bulle. Le refus revient du serveur, dans son étape.
			$h .= $form->openAjax('/shop/:doStart', ['id' => 'shop-start-form', 'autocomplete' => 'off', 'novalidate']);

				$h .= $form->hidden('structure', $eStructure);
				$h .= $form->hidden('shared', $eShop['shared']);
				$h .= $form->hidden('source', $eShop['shared'] ? 'date-catalog' : 'date-direct');
				// « Passer cette étape » le passe à 0 avant d'envoyer : l'envoi ajax ne porte
				// pas la valeur du bouton cliqué (`form.js`, `form.form()`).
				$h .= $form->hidden('date', 1);

				$h .= '<div class="util-card onboarding-panel onboarding-panel-plain">';

					$h .= '<div class="onboarding-steps">';

						$h .= $this->getProgress($slugs);

						foreach($slugs as $step => $slug) {

							$h .= match($slug) {
								'shop' => $this->getStepShop($form, $eStructure, $step),
								'name' => $this->getStepName($form, $eShop, $step),
								'point' => $this->getStepPoint($form, $eDate, $step),
								'date' => $this->getStepDate($form, $eDate, $step),
							};

						}

						$h .= $this->getTips($slugs);

					$h .= '</div>';

				$h .= '</div>';

			$h .= $form->close();

		$h .= '</div>';

		return $h;

	}

	/**
	 * Les étapes de cette structure, numérotées à partir de 1 : une seule source pour les numéros, que
	 * la barre, les noms, les conseils et les sections lisent tous.
	 */
	public static function getStepSlugs(Shop $eShop): array {

		$slugs = ($eShop['shared'] === FALSE) ? ['shop', 'name'] : ['name'];

		if($eShop['hasPoint']) {
			$slugs[] = 'point';
		}

		$slugs[] = 'date';

		return array_combine(range(1, count($slugs)), $slugs);

	}

	/**
	 * La barre dit ce qui a été fait, pas où l'on est : ses segments ne portent pas `data-step`, et
	 * c'est `ShopStart` qui remplit celui d'une étape quand on continue, jamais quand on la passe.
	 */
	protected function getProgress(array $slugs): string {

		$names = [
			'shop' => s("L'ouverture"),
			'name' => s("Le nom"),
			'point' => s("Les livraisons"),
			'date' => s("Les commandes"),
			'join' => s("La boutique"),
		];

		$h = '<div class="onboarding-progress">';

			$h .= '<div class="onboarding-stepper">';
				foreach($slugs as $step => $slug) {
					$h .= '<span data-onboarding-name="'.$step.'"></span>';
				}
			$h .= '</div>';

			$h .= '<div class="onboarding-progress-label onboarding-progress-names">';
				foreach($slugs as $step => $slug) {
					$h .= '<span data-onboarding-name="'.$step.'" data-name="'.encode($names[$slug]).'">'.$names[$slug].'</span>';
				}
			$h .= '</div>';

		$h .= '</div>';

		return $h;

	}

	/**
	 * Le choix n'est lu par aucune action : une boutique partagée naît d'un groupement, donc la
	 * seconde tuile quitte le parcours pour le démarrage d'un groupement au lieu de fixer `shared`. La troisième
	 * porte le code d'invitation, que « Continuer » fait valider par le serveur (`data-check` sur la
	 * tuile) : la réponse remplace alors la suite du parcours par la confirmation (`getStepJoin()`), la
	 * forme décidée le 26/09/2026 (planche `13-onboarding/planche/embranchement.py`,
	 * banc « tuile »). Elle est refusée à une structure sans statut juridique, qui n'a ni produits ni
	 * catalogues à y vendre. Les tuiles portent tout de même un nom, `start` : sans lui, chacune
	 * est son propre groupe de boutons radio, et cocher la première ne décoche pas la troisième.
	 */
	protected function getStepShop(\util\FormUi $form, \structure\Structure $eStructure, int $step): string {

		$tiles = [
			'personal' => [s("Créer une boutique personnelle"), s("Vous êtes le seul à y vendre, avec vos produits, vos livraisons et vos clients."), []],
			'shared' => [s("Créer une boutique avec d'autres producteurs"), s("Vos clients commandent à plusieurs producteurs en une fois, et chaque producteur prépare et facture ses commandes. Elle appartient à un groupement de producteurs, que vous créez d'abord."), ['data-href' => '/demarrer/groupement']],
		];

		if($eStructure->isLegal()) {
			$tiles['join'] = [s("Rejoindre une boutique"), s("Avec le code d'invitation reçu par e-mail, pour vendre dans la boutique d'un groupement."), ['data-check' => '/shop/:doStartJoin']];
		}

		$key = $form->group(
			s("Le code d'invitation"),
			$form->text('key', NULL, ['placeholder' => 'k7f2ap', 'autocomplete' => 'off'])
		);

		$h = '<section class="onboarding-step" data-step="'.$step.'">';

			$h .= '<h2>'.s("Par où commencez-vous ?").'</h2>';

			$h .= '<div class="onboarding-tiles">';
				$h .= $form->radios('start', array_combine(array_keys($tiles), array_keys($tiles)), 'personal', [
					'required' => TRUE,
					'callbackRadioContent' => fn(string $value) => \main\DesignUi::getOnboardingTile($tiles[$value][0], $tiles[$value][1], ($value === 'join') ? $key : NULL),
					'callbackRadioAttributes' => fn($option, $value) => $tiles[$value][2]
				]);
			$h .= '</div>';

			$h .= $this->getFooter();

		$h .= '</section>';

		return $h;

	}

	/**
	 * La branche « Rejoindre » n'est connue qu'une fois le code validé (`/shop/:doStartJoin`) : sa barre
	 * et sa confirmation arrivent dans la réponse, et `ShopStart.branch()` les pose à la place de la
	 * suite de la création. La numérotation reste celle du parcours, l'étape 1 étant commune.
	 */
	public function getJoinProgress(): string {
		return $this->getProgress([1 => 'shop', 2 => 'join']);
	}

	/**
	 * Le bouton poste le formulaire du parcours vers l'acceptation d'une invitation : un formulaire ne
	 * s'imbrique pas dans un autre, et `data-ajax-submit` change la cible du seul envoi. Le texte est
	 * celui de l'écran d'invitation (`InviteUi::checkProducer()`), mais pas son choix de structure :
	 * la mise en route est ouverte pour une structure, c'est elle qui rejoint la boutique, et
	 * `/shop/:doStartJoin` a refusé le code si elle ne le peut pas.
	 */
	public function getStepJoin(\structure\Invite $eInvite, \structure\Structure $eStructure): string {

		$form = new \util\FormUi();
		$ui = new \structure\InviteUi();

		$h = '<section class="onboarding-step" data-step="2">';

			$h .= '<h2>'.encode($eInvite['eShop']['name']).'</h2>';

			$h .= $form->hidden('do', TRUE);

			$h .= '<p>'.$ui->getProducerText($eInvite).'</p>';
			$h .= $form->hidden('structureProducer', $eStructure);

			$h .= '<div class="onboarding-footer">';
				$h .= '<div class="onboarding-footer-main">';
					$h .= '<a class="btn btn-primary" data-ajax-submit="/structure/invite:doJoin">'.s("Rejoindre la boutique").'</a>';
				$h .= '</div>';
			$h .= '</div>';

		$h .= '</section>';

		return $h;

	}

	protected function getStepName(\util\FormUi $form, Shop $eShop, int $step): string {

		$h = '<section class="onboarding-step" data-step="'.$step.'">';

			$h .= '<h2>'.s("Le nom et l'adresse de votre boutique").'</h2>';

			// La mise en garde sur une adresse déjà communiquée n'a pas d'objet à la création.
			$h .= $form->dynamicGroups($eShop, ['name*', 'fqn*', 'email'.($eShop['shared'] ? '*' : ''), 'type*'], [
				'fqn*' => function(\PropertyDescriber $d) {
					$d->labelAfter = NULL;
				},
				'type*' => ShopUi::getTypeDescriber($eShop['structure'], 'create')
			]);

			$h .= $this->getFooter('/shop/:doStartName');

		$h .= '</section>';

		return $h;

	}

	/**
	 * Les champs de la date vivent dans la tuile qui les demande : ils tiennent au choix, pas à
	 * l'étape (retour du 24/09). « Plusieurs dates » reste au panneau de programmation,
	 * elle demande un rythme et une période.
	 */
	protected function getStepDate(\util\FormUi $form, Date $eDate, int $step): string {

		$tiles = [
			'0' => [s("Avant chaque livraison"), s("Vous fixez un jour de livraison, vos clients commandent pendant la période qui précède.")],
			'1' => [s("Quand ils veulent"), s("La boutique reste ouverte en permanence, sans jour de livraison.")],
		];

		// Sans « Le » devant la livraison, les trois dates partagent le même bord gauche. Les libellés
		// répondent ici à « comment vos clients commandent », le panneau de programmation garde les siens.
		$fields = $form->dynamicGroups($eDate, ['deliveryDate*', 'orderStartAt*', 'orderEndAt*'], [
			'deliveryDate*' => function(\PropertyDescriber $d) {
				$d->prepend = NULL;
				$d->label = s("Jour de livraison");
			},
			'orderEndAt*' => function(\PropertyDescriber $d) {
				$d->label = s("Fermeture des commandes");
			}
		]);

		$h = '<section class="onboarding-step" data-step="'.$step.'">';

			$h .= '<h2>'.s("Comment vos clients commandent").'</h2>';

			$h .= '<div class="onboarding-tiles" data-wrapper="continuous">';
				$h .= $form->radios('continuous', ['0' => '0', '1' => '1'], '0', [
					'required' => TRUE,
					'callbackRadioContent' => fn(string $value) => \main\DesignUi::getOnboardingTile($tiles[$value][0], $tiles[$value][1], ($value === '0') ? $fields : NULL)
				]);
			$h .= '</div>';

			$h .= '<div class="onboarding-footer">';
				$h .= $this->getSkip();
				$h .= '<div class="onboarding-footer-main">';
					$h .= $form->submit(s("Ouvrir ma boutique"), ['class' => 'btn btn-primary', 'data-waiter' => s("Ouverture en cours")]);
				$h .= '</div>';
			$h .= '</div>';

		$h .= '</section>';

		return $h;

	}

	/**
	 * Rien n'est coché d'avance (décidé le 27/09/2026). Une structure qui a déjà ses modes de livraison
	 * coche ceux de cette date, et le titre de l'étape tient lieu de libellé ; elle peut aussi en créer,
	 * derrière un bouton. Les modes cochés et ceux que créent les tuiles se cumulent sur la date
	 * (`ShopLib::prepareStartDatePoints()`). Une tuile crée autant de modes que de séries, et
	 * plusieurs points de retrait dans la sienne (planche `13-onboarding/planche/cumul.html`,
	 * direction A, tranchée le 26/09/2026) : les champs sont ceux du panneau d'ajout
	 * (`PointUi::create()`), sans les informations aux clients. « Passer cette étape » ouvre la boutique
	 * sans date ni mode (`ShopStart.skip()`), une date ne pouvant pas se passer de mode.
	 */
	protected function getStepPoint(\util\FormUi $form, Date $eDate, int $step): string {

		$h = '<section class="onboarding-step" data-step="'.$step.'">';

			$h .= '<h2>'.s("Comment vos clients reçoivent leur commande").'</h2>';

			$tiles = [
				Point::PLACE => [s("En point de retrait"), s("Vos clients viennent chercher leur commande au lieu que vous indiquez.")],
				Point::TOUR => [s("En livraison à domicile"), s("Vous livrez vos clients chez eux, dans les zones que vous desservez.")],
				Point::SHIPPING => [s("Par transporteur"), s("Un prestataire livre vos clients à leur adresse.")],
			];

			$cPoint = $eDate['cPointCreate'];

			$values = array_combine($cPoint->getKeys(), $cPoint->getKeys());

			$create = '<div class="onboarding-tiles">';
				$create .= $form->checkboxes('pointCreate[]', $values, [], [
					'all' => FALSE,
					'callbackCheckboxContent' => fn(string $value) => \main\DesignUi::getOnboardingTile($tiles[$value][0], $tiles[$value][1], $this->getPointSeries($form, $cPoint[$value], $value))
				]);
			$create .= '</div>';

			if($eDate['ccPoint']->notEmpty()) {

				// Le champ sans son groupe : le titre de l'étape est son libellé, et le renvoi aux paramètres de
				// la boutique, qui n'existe pas encore, ne mènerait nulle part.
				$h .= '<div data-wrapper="points">';
					$h .= $form->dynamicField($eDate, 'points');
				$h .= '</div>';

				// Planche `13-onboarding/planche/miseenroute.html`, question 1 tranchée B le
				// 27/09/2026 : qui a déjà ses modes coche d'abord l'un d'eux, la création se déplie à la demande.
				$h .= '<div class="mb-2">';
					$h .= '<a class="btn btn-outline-primary" data-action="shop-start-point-create">'.\Asset::icon('plus-circle').' '.s("Créer un nouveau mode de livraison").'</a>';
				$h .= '</div>';

				$h .= '<div class="hide" data-point-create>'.$create.'</div>';

			} else {
				$h .= $create;
			}

			// « Passer cette étape » l'active avant d'envoyer (`ShopStart.skip()`) : sans lui, aucun
			// mode choisi est un refus, et la boutique ne s'ouvrirait pas.
			$h .= $form->hidden('pointCreate[]', 'later', ['disabled' => 'disabled', 'data-skip' => 'true']);

			$h .= $this->getPointNone($form);

			// Le refus d'un choix vide a son propre porteur : `Lime.Alert` pose le message dans la première
			// étiquette du groupe nommé, qui serait celle d'une tuile décochée, donc masquée.
			$h .= '<div data-wrapper="pointCreate"></div>';

			if($cPoint->offsetExists(Point::PLACE)) {
				$h .= '<template id="shop-start-place-template">'.$this->getPointMore($form, $cPoint[Point::PLACE]).'</template>';
			}

			$h .= $this->getFooter('/shop/:doStartPoint', skip: TRUE);

		$h .= '</section>';

		return $h;

	}

	/**
	 * Le réglage `hasPoint` de la boutique, que l'écran d'une date renvoie aux paramètres de la boutique
	 * et que la mise en route pose ici, la boutique n'existant pas encore. Le champ caché porte la valeur
	 * par défaut et la case, postée après lui sous le même nom, la remplace : PHP garde la dernière
	 * valeur reçue. La case exclut les autres choix de l'étape (`ShopStart.choosePoint()`), une
	 * boutique sans choix du mode de livraison n'en donnant aucun à sa date.
	 */
	protected function getPointNone(\util\FormUi $form): string {

		$h = $form->hidden('hasPoint', 1);

		$h .= '<div class="onboarding-tiles">';
			$h .= $form->checkboxes('hasPoint', ['0' => '0'], [], [
				'all' => FALSE,
				'callbackCheckboxContent' => fn() => \main\DesignUi::getOnboardingTile(s("Mes clients ne choisissent pas de mode de livraison"), s("Vous leur indiquez vous-même comment ils reçoivent leur commande.")),
				'callbackCheckboxAttributes' => fn() => ['data-exclusive' => 'true']
			]);
		$h .= '</div>';

		return $h;

	}

	/**
	 * La première série de champs d'une tuile, et pour le point de retrait le lien qui en ajoute
	 * d'autres (`ShopStart.addPlace()`, jusqu'à `ShopLib::START_PLACES_MAX`).
	 */
	protected function getPointSeries(\util\FormUi $form, Point $ePoint, string $type): string {

		$h = $this->getPointFields($form, $ePoint, $type.'-0');

		if($type === Point::PLACE) {
			$h .= '<div class="onboarding-tile-add">';
				$h .= '<a class="btn btn-outline-primary btn-sm" data-action="shop-start-place-add" data-max="'.ShopLib::START_PLACES_MAX.'">'.\Asset::icon('plus-circle').' '.s("Ajouter un point de retrait").'</a>';
			$h .= '</div>';
		}

		return $h;

	}

	/**
	 * Un point de retrait de plus, sous un filet, avec son rang et son « Retirer ». `__i__` est
	 * remplacé à l'ajout par le compteur de `ShopStart.addPlace()`.
	 */
	protected function getPointMore(\util\FormUi $form, Point $ePoint): string {

		$h = '<div class="onboarding-tile-more">';
			$h .= '<div class="onboarding-tile-more-head">';
				$h .= '<b>'.s("Point de retrait {value}", '<span data-rank></span>').'</b>';
				$h .= '<a class="btn btn-sm btn-outline-primary" data-action="shop-start-place-remove">'.s("Retirer").'</a>';
			$h .= '</div>';
			$h .= $this->getPointFields($form, $ePoint, Point::PLACE.'-__i__');
		$h .= '</div>';

		return $h;

	}

	/**
	 * Chaque série porte un index, `<type>-<rang>` : ses champs en sont nommés (`point[name][place-0]`),
	 * et ses refus aussi par `buildIndex()` (`name[place-0]`), sans quoi ils se poseraient sur le nom
	 * de la boutique. L'identifiant du champ le porte également : l'aléa que tire `FormUi` serait
	 * recopié tel quel dans chaque série sortie du gabarit, et l'étiquette désignerait la première.
	 */
	protected function getPointFields(\util\FormUi $form, Point $ePoint, string $index): string {

		$properties = match($ePoint['type']) {
			Point::PLACE => ['name*', 'place*', 'address*'],
			Point::HOME => match($ePoint['mode']) {
				Point::SHIPPING => ['name*'],
				Point::TOUR => ['name*', 'zone*']
			}
		};

		if($ePoint->acceptSlot()) {
			$properties[] = 'slotStart';
		}

		$h = '';

		foreach($properties as $property) {

			$h .= $form->dynamicGroup($ePoint, $property, function(\PropertyDescriber $d) use($property, $index) {

				$property = rtrim($property, '*');

				$d->name = 'point['.$property.']['.$index.']';
				$d->wrapper = ($property === 'slotStart') ? 'slotStart['.$index.'] slotEnd['.$index.']' : $property.'['.$index.']';
				$d->attributes['id'] = 'shop-start-'.$property.'-'.$index;

			});

		}

		return $h;

	}

	/**
	 * `$check` fait valider l'étape par le serveur avant d'avancer (`ShopStart.next()`) : un refus
	 * s'affiche sur l'étape qui l'a causé, et non deux étapes plus loin à « Ouvrir ma boutique ».
	 * `$skip` ajoute « Passer cette étape », qui ouvre la boutique sans date (`ShopStart.skip()`).
	 */
	protected function getFooter(?string $check = NULL, bool $skip = FALSE): string {

		$h = '<div class="onboarding-footer">';
			if($skip) {
				$h .= $this->getSkip();
			}
			$h .= '<div class="onboarding-footer-main">';
				$h .= '<a class="btn btn-primary" data-action="shop-start-next"';
					if($check !== NULL) {
						$h .= ' data-check="'.$check.'"';
					}
				$h .= '>'.s("Continuer").'</a>';
			$h .= '</div>';
		$h .= '</div>';

		return $h;

	}

	/**
	 * Passer une étape ne répond pas à l'étape : le composant lui réserve `onboarding-footer-side`,
	 * face au bouton qui avance, et jamais une tuile parmi les choix.
	 */
	protected function getSkip(): string {
		return '<div class="onboarding-footer-side"><a class="btn btn-outline-primary" data-action="shop-start-skip">'.s("Passer cette étape").'</a></div>';
	}

	/**
	 * Le parcours n'a pas d'aperçu : le conseil de l'étape courante, que `MainOnboarding.goTo()`
	 * désigne, se pose au bas des questions. Seule la date en a un, parce que rien d'autre à l'écran
	 * ne dit pourquoi les commandes se ferment avant la livraison : le choix de la boutique et son
	 * adresse se disent déjà dans leurs tuiles et leurs champs. Le cadre se masque de lui-même aux
	 * étapes sans conseil (`onboarding.css`, `.onboarding-tip`).
	 */
	protected function getTips(array $slugs): string {

		$tips = [
			'date' => s("Les commandes se ferment avant la livraison, ce qui vous laisse le temps de récolter et de préparer les paniers."),
		];

		$h = '<div class="util-card onboarding-tip">'.\Asset::icon('info-circle').'<div>';
			foreach(array_intersect($slugs, array_keys($tips)) as $step => $slug) {
				$h .= '<span data-onboarding-tip="'.$step.'">'.$tips[$slug].'</span>';
			}
		$h .= '</div></div>';

		return $h;

	}

}
?>
