<?php
namespace amap;

class ConfigurationUi {

	public function __construct() {

		\Asset::js('amap', 'configuration.js');

	}

	public static function urlUpdate(\structure\Structure $eStructure): string {
		return '/amap/configuration:update?amap='.$eStructure['id'];
	}

	public static function urlWindow(\structure\Structure $eStructure): string {
		return '/amap/configuration:updateWindow?amap='.$eStructure['id'];
	}

	public static function urlOutOfStock(\shop\Shop $eShop): string {
		return '/shop/configuration:updateOutOfStock?id='.$eShop['id'];
	}

	public static function urlFeatures(\structure\Structure $eStructure): string {
		return '/ferme/'.$eStructure['id'].'/configuration/fonctionnalites';
	}

	public static function urlMembership(\structure\Structure $eStructure): string {
		return '/ferme/'.$eStructure['id'].'/configuration/cotisation';
	}

	public static function urlDuty(\structure\Structure $eStructure): string {
		return '/ferme/'.$eStructure['id'].'/configuration/permanences';
	}

	public static function urlForm(\structure\Structure $eStructure): string {
		return '/ferme/'.$eStructure['id'].'/configuration/formulaire';
	}

	public static function urlRemind(\structure\Structure $eStructure): string {
		return '/ferme/'.$eStructure['id'].'/configuration/rappels';
	}

	/** L'écran où le bureau rédige la charte, `urlCharter()` étant la page où on la lit. */
	public static function urlCharterSettings(\structure\Structure $eStructure): string {
		return '/ferme/'.$eStructure['id'].'/configuration/charte';
	}

	public static function urlCharter(\structure\Structure $eStructure): string {
		return '/amap/'.$eStructure['id'].'/charte';
	}

	/** L'adresse que porte le document d'engagement, lu hors du site, donc absolue. */
	public static function urlCharterAbsolute(\structure\Structure $eStructure): string {
		return \Lime::getUrl().self::urlCharter($eStructure);
	}

	public static function urlCharterFile(\structure\Structure $eStructure): string {
		return self::urlCharter($eStructure).'/pdf';
	}

	public static function getCharterFilename(\structure\Structure $eStructure): string {
		return s("Charte de {value}", $eStructure['name']).'.pdf';
	}

	/**
	 * L'ouverture du lien que porte chaque case « J'ai lu la charte », dans un nouvel onglet : le
	 * formulaire qu'on remplit ou le panneau qu'on signe reste ouvert derrière.
	 */
	public static function getCharterLink(\structure\Structure $eStructure): string {
		return '<a href="'.self::urlCharter($eStructure).'" target="_blank">';
	}

	public function update(Configuration $eConfiguration): \Panel {

		$weekdays = [];

		foreach(Configuration::WEEKDAYS as $weekday) {
			$weekdays[$weekday] = lcfirst(\util\DateUi::getDayName($weekday));
		}

		$form = new \util\FormUi();

		$h = $form->openAjax('/amap/configuration:doUpdate', ['id' => 'amap-configuration-update']);

			$h .= $form->hidden('amap', $eConfiguration['amap']);

			$h .= $form->dynamicGroups($eConfiguration, ['day']);

			$h .= $form->group(
				content: $form->submit(s("Enregistrer"))
			);

		$h .= $form->close();

		return new \Panel(
			id: 'panel-amap-configuration-update',
			title: s("Le jour de distribution"),
			body: $h
		);

	}

	public function updateWindow(Configuration $eConfiguration): \Panel {

		$weekdays = [];

		foreach(Configuration::WEEKDAYS as $weekday) {
			$weekdays[$weekday] = lcfirst(\util\DateUi::getDayName($weekday));
		}

		$form = new \util\FormUi();

		// Le jour de distribution, les noms et les numéros des jours voyagent sur le formulaire, avec
		// les textes de l'addon : le script recalcule « le jeudi » pendant la saisie, avec le calcul de
		// `Configuration::getOrderWeekday()`, et retire le jour quand il ne peut pas le dire.
		$h = $form->openAjax('/amap/configuration:doUpdateWindow', [
			'id' => 'amap-configuration-window',
			'data-day' => $eConfiguration['day'],
			'data-weekdays' => json_encode($weekdays),
			'data-days' => json_encode(Configuration::WEEKDAYS),
			'data-label-weekday' => self::getWindowLabel('{day}'),
			'data-label-empty' => self::getWindowLabel(NULL),
			'data-label-same-day' => self::getWindowLabel(NULL, 0)
		]);

			$h .= $form->hidden('amap', $eConfiguration['amap']);

			// Boutique éteinte, l'ouverture n'ouvre rien, la grille d'un contrat prenant les commandes dès
			// que la date existe : le panneau ne règle que la fin (`ConfigurationLib::getPropertiesWindowPanel()`).
			$h .= $form->dynamicGroups($eConfiguration, $eConfiguration->hasFeature('shop') ? ['orderStartDays', 'orderEndDays'] : ['orderEndDays']);

			$h .= $form->group(
				content: $form->submit(s("Enregistrer"))
			);

		$h .= $form->close();

		return new \Panel(
			id: 'panel-amap-configuration-window',
			title: s("La prise des commandes"),
			body: $h
		);

	}

	/**
	 * Le seul réglage que l'AMAP fait sur sa boutique, écrit par la boutique (`/shop/configuration:doUpdateOutOfStock`).
	 * Les deux choix disent « adhérents » là où le describer de la boutique d'une ferme dit « clients ».
	 */
	public function updateOutOfStock(\shop\Shop $eShop): \Panel {

		$form = new \util\FormUi();

		$h = $form->openAjax('/shop/configuration:doUpdateOutOfStock', ['id' => 'shop-out-of-stock']);

			$h .= $form->hidden('id', $eShop);

			$h .= $form->dynamicGroup($eShop, 'outOfStock', function(\PropertyDescriber $d) {
				$d->label = s("Quand un produit est en rupture de stock");
				$d->values = [
					\shop\Shop::SHOW => s("Le montrer aux adhérents avec la mention <i>Rupture de stock</i>"),
					\shop\Shop::HIDE => s("Le cacher aux adhérents")
				];
			});

			$h .= $form->group(
				content: $form->submit(s("Enregistrer"))
			);

		$h .= $form->close();

		return new \Panel(
			id: 'panel-shop-out-of-stock',
			title: s("Les produits en rupture de stock"),
			body: $h
		);

	}

	public function getMembershipForm(Configuration $eConfiguration): string {

		$form = new \util\FormUi();

		\Asset::css('amap', 'membershipPrice.css');

		$h = $form->openAjax('/amap/configuration:doUpdateMembership', [
			'id' => 'amap-configuration-membership',
			'data-transfer' => $eConfiguration['eMethodTransfer']->empty() ? '' : $eConfiguration['eMethodTransfer']['id'],
			'data-check' => $eConfiguration['eMethodCheck']->empty() ? '' : $eConfiguration['eMethodCheck']['id']
		]);

			$h .= $form->hidden('amap', $eConfiguration['amap']);

			$h .= $this->getMembershipPriceGroup($form, $eConfiguration);

			$h .= $form->dynamicGroups($eConfiguration, ['membershipPer', 'membershipRenewAt', 'membershipRenewDate', 'membershipPaidOn', 'membershipMethods', 'membershipCheckOrder', 'membershipIban', 'membershipTransferLabel', 'emailMembership', 'emailMembershipDays']);

			$h .= $form->group(
				content: $form->submit(s("Enregistrer"))
			);

		$h .= $form->close();

		// Le gabarit que le script clone vit à côté du formulaire, comme celui des postes de permanence :
		// la même méthode rend les lignes posées et la ligne ajoutée.
		$h .= '<template id="amap-membership-price-template">'.self::getMembershipPriceLine($form, '{index}', NULL, NULL).'</template>';

		return $h;

	}

	/**
	 * Les tarifs, une ligne par tarif sur le modèle des postes de permanence. Une liste vide s'ouvre sur
	 * une ligne : un groupe sans champ n'annonce pas ce qu'il attend, et la laisser vide veut dire
	 * « aucune cotisation ».
	 */
	protected function getMembershipPriceGroup(\util\FormUi $form, Configuration $eConfiguration): string {

		$h = '<div id="amap-membership-price-lines">';

			$index = 0;

			foreach($eConfiguration['cMembershipPrice'] as $eMembershipPrice) {
				$h .= self::getMembershipPriceLine($form, $index++, $eMembershipPrice['name'], $eMembershipPrice['amount']);
			}

			if($index === 0) {
				$h .= self::getMembershipPriceLine($form, $index++, NULL, NULL);
			}

		$h .= '</div>';

		// `onrender` pour la même raison que l'ajout d'un poste : la page arrive par ajax.
		$h .= '<a id="amap-membership-price-add" onrender="AmapConfiguration.refreshPrices()" class="btn btn-sm btn-outline-primary" data-index="'.$index.'" data-limit="'.MembershipPrice::LIMIT.'">'.\Asset::icon('plus-circle').' '.s("Ajouter un tarif").'</a>';

		// Un `data-wrapper` propre au groupe : sans lui, le groupe prendrait le nom du dernier montant
		// rendu, et le refus de ce montant s'afficherait une seconde fois sous « Tarifs ».
		return $form->group(s("Tarifs"), $h, ['for' => FALSE, 'data-wrapper' => 'membershipPrices']);

	}

	protected static function getMembershipPriceLine(\util\FormUi $form, string|int $index, ?string $name, ?float $amount): string {

		$fields = $form->text('name['.$index.']', $name, ['placeholder' => s("Nom du tarif"), 'maxlength' => MembershipPrice::model()->getPropertyRange('name')[1], 'class' => 'amap-membership-price-name']);
		$fields .= $form->number('amount['.$index.']', $amount, ['min' => 0, 'step' => 0.01, 'placeholder' => s("Montant"), 'class' => 'amap-membership-price-amount']);
		$fields .= $form->unit(s("€"));
		$fields .= '<a class="btn btn-only-icon btn-outline-danger amap-membership-price-remove">'.\Asset::icon('x-lg').'</a>';

		return '<div class="amap-membership-price-line mb-1" data-wrapper="name['.$index.'] amount['.$index.']">'.$form->inputGroup($fields, ['class' => 'input-group-wrap']).'</div>';

	}

	/** Le montant annoncé : celui du tarif quand il n'y en a qu'un, l'écart entre le plus bas et le plus haut sinon. */
	public static function getMembershipPrices(float $from, float $to): string {

		if($from === $to) {
			return MembershipPriceUi::getAmount($from);
		}

		return s("de {from} à {to}", ['from' => \util\TextUi::money($from), 'to' => \util\TextUi::money($to)]);

	}

	/**
	 * Le montant que paie un adhérent : celui du tarif quand il n'y en a qu'un, chaque tarif sous son
	 * nom sinon. Une fourchette « de … à » laisserait l'adhérent deviner lequel est le sien.
	 */
	public static function getMembershipPricesByName(\Collection $cMembershipPrice): string {

		if($cMembershipPrice->count() === 1) {
			return MembershipPriceUi::getAmount($cMembershipPrice->first()['amount']);
		}

		$prices = $cMembershipPrice->makeArray(fn(MembershipPrice $eMembershipPrice) => ($eMembershipPrice['amount'] === 0.0)
			? s("rien {price}", ['price' => MembershipPriceUi::getAtPrice($eMembershipPrice['name'])])
			: s("{amount} {price}", ['amount' => \util\TextUi::money($eMembershipPrice['amount']), 'price' => MembershipPriceUi::getAtPrice($eMembershipPrice['name'])]));

		return SubscriptionPaymentUi::getList($prices, choice: TRUE);

	}

	/**
	 * La page du formulaire public : son adresse, ce que le foyer y remplit, et ce que le bureau en
	 * attend.
	 *
	 * L'adresse se copie plutôt qu'elle ne se retape : c'est elle que le collectif colle dans un
	 * courriel ou sur son site, et elle porte l'identifiant de la structure, que personne ne connaît
	 * par cœur.
	 *
	 * Les quatre oui/non s'appliquent au geste, chacun par son interrupteur. Seules les valeurs qui se
	 * tapent ont leur « Enregistrer » : le texte d'accueil, la capacité et le délai de confirmation.
	 */
	public function getFormForm(\structure\Structure $eStructure, Configuration $eConfiguration): string {

		$h = '<dl class="util-presentation util-presentation-1">';
			$h .= '<dt>'.s("Adresse").'</dt>';
			$h .= '<dd class="util-presentation-fill">';
				$h .= '<a href="'.MembershipRequestUi::urlPublic($eStructure).'" id="amap-form-url" target="_blank">'.encode(MembershipRequestUi::urlPublicAbsolute($eStructure)).'</a> ';
				$h .= \util\TextUi::copy('#amap-form-url', s("Adresse copiée"), s("Copier"), 'btn btn-sm btn-outline-primary');
			$h .= '</dd>';
		$h .= '</dl>';

		$h .= $this->getFormWelcomeForm($eConfiguration);

		$h .= \main\DesignUi::getTitle('h4', s("Ce que le formulaire demande"), class: 'mt-2');

		$rows = '';

		// Charte éteinte, sa case n'est demandée nulle part (`Configuration::getFormFieldsAsked()`) : sa
		// rangée part avec elle, et le champ revient tel qu'il était quand la charte se rallume.
		foreach(array_keys(MembershipRequestUi::getFieldQuestions()) as $field) {

			if($field === MembershipRequest::FIELD_CHARTER and $eConfiguration->hasFeature('charter') === FALSE) {
				continue;
			}

			$rows .= self::getFormFieldRow($eConfiguration, $field);

		}

		$h .= self::getFormList($rows);

		$h .= \main\DesignUi::getTitle('h4', s("Ce que le bureau attend"), class: 'mt-2');

		$h .= self::getFormList(
			self::getFormEmailRow($eConfiguration).
			'<div class="util-deck-content">'.$this->getFormCapacityForm($eConfiguration).'</div>'.
			'<div class="util-deck-content">'.$this->getFormConfirmDaysForm($eConfiguration).'</div>'
		);

		return $h;

	}

	/**
	 * Le texte que le formulaire public affiche sous son titre, dans le même éditeur que la charte. Il
	 * se range entre l'adresse et les champs, l'ordre dans lequel le foyer lit le formulaire.
	 */
	private function getFormWelcomeForm(Configuration $eConfiguration): string {

		$form = new \util\FormUi();

		$h = '<div class="util-block mt-2">';

			$h .= $form->openAjax('/amap/configuration:doUpdateFormWelcome', ['id' => 'amap-configuration-form-welcome']);

				$h .= $form->hidden('amap', $eConfiguration['amap']);

				$h .= $form->dynamicGroup($eConfiguration, 'formWelcome');

				$h .= $form->group(
					content: $form->submit(s("Enregistrer"))
				);

			$h .= $form->close();

		$h .= '</div>';

		return $h;

	}

	private static function getFormList(string $content): string {

		$h = '<div class="util-cards util-cards-1">';
			$h .= \main\DesignUi::getDeckFold($content);
		$h .= '</div>';

		return $h;

	}

	public static function getFormFieldRowId(string $field): string {
		return 'amap-form-field-'.$field;
	}

	/**
	 * Un champ facultatif du formulaire et son interrupteur.
	 *
	 * L'interrupteur poste l'état voulu et non « inverser » : une requête rejouée, par un double clic
	 * ou une reprise du réseau, repose la même valeur au lieu de défaire la première.
	 *
	 * Celui de la charte est verrouillé tant qu'elle n'a ni texte ni PDF, la case ne pouvant mener
	 * nulle part : sa raison mène à l'écran qui la rédige. Il l'est aussi allumé, état qu'un
	 * collectif a pu poser avant que la charte ne s'écrive, où le formulaire ne propose pas la case.
	 */
	public static function getFormFieldRow(Configuration $eConfiguration, string $field): string {

		$active = in_array($field, $eConfiguration['formFields'], TRUE);
		$locked = (
			$field === MembershipRequest::FIELD_CHARTER and
			$eConfiguration->isCharterWritten() === FALSE
		);

		$attributes = [
			'data-ajax' => '/amap/configuration:doUpdateFormField',
			'post-amap' => $eConfiguration['amap']['id'],
			'post-field' => $field,
			'post-value' => $active ? 0 : 1,
			'disabled' => $locked,
		];

		$h = '<div class="util-deck-row" id="'.self::getFormFieldRowId($field).'">';
			$h .= '<div class="util-deck-row-name">';
				$h .= MembershipRequestUi::getFieldQuestions()[$field];
				if($locked) {
					$h .= \util\FormUi::info(self::getCharterLockReason($eConfiguration, $active));
				}
			$h .= '</div>';
			$h .= '<div class="util-deck-aside">'.\util\TextUi::switch($attributes, $active, textOn: s("Oui"), textOff: s("Non")).'</div>';
		$h .= '</div>';

		return $h;

	}

	private static function getCharterLockReason(Configuration $eConfiguration, bool $active): string {

		$link = '<a href="'.self::urlCharterSettings($eConfiguration['amap']).'">';

		if($active) {
			return s("Le formulaire ne propose pas la case tant que <link>la charte</link> n'a ni texte ni PDF.", ['link' => $link]);
		}

		return s("Rédigez d'abord <link>la charte</link> ou joignez-lui un PDF.", ['link' => $link]);

	}

	public static function getFormEmailRow(Configuration $eConfiguration): string {

		// `post-email-form` et non `post-emailForm` : l'analyseur HTML abaisse les noms d'attributs, et
		// c'est le tiret que `Element.post()` (`lime.js`) remonte en majuscule.
		$attributes = [
			'data-ajax' => '/amap/configuration:doUpdateFormEmail',
			'post-amap' => $eConfiguration['amap']['id'],
			'post-email-form' => $eConfiguration['emailForm'] ? 0 : 1,
		];

		$h = '<div class="util-deck-row" id="amap-form-email">';
			$h .= '<span class="util-deck-row-name">'.self::p('emailForm')->label.'</span>';
			$h .= '<div class="util-deck-aside">'.\util\TextUi::switch($attributes, $eConfiguration['emailForm'], textOn: s("Oui"), textOff: s("Non")).'</div>';
		$h .= '</div>';

		return $h;

	}

	/**
	 * Le texte de la charte, dans le même éditeur que la présentation d'un producteur, et le PDF qui
	 * peut l'accompagner, la charte du réseau par exemple.
	 *
	 * L'écran suit la charte et non le formulaire d'adhésion : la signature d'une souscription propose
	 * aussi la charte (`Subscription.l.php`), et une AMAP sans formulaire d'adhésion la rédige donc ici
	 * comme les autres. Le texte s'écrit avant que le formulaire demande la case, c'est dans cet ordre que le
	 * collectif procède, son interrupteur restant verrouillé tant que la charte n'a ni texte ni PDF.
	 * Le PDF part dès qu'il est choisi, par sa propre requête, et « Enregistrer » ne concerne que le
	 * texte.
	 */
	public function getCharterForm(\structure\Structure $eStructure, Configuration $eConfiguration): string {

		$form = new \util\FormUi();

		$h = '<div class="util-block">';

			$h .= $form->openAjax('/amap/configuration:doUpdateCharter', ['id' => 'amap-configuration-charter']);

				$h .= $form->hidden('amap', $eConfiguration['amap']);

				$h .= $form->dynamicGroup($eConfiguration, 'charter');

				$h .= $form->group(s("PDF joint"), self::getCharterFile($eStructure, $eConfiguration));

				$h .= $form->group(
					content: $form->submit(s("Enregistrer"))
				);

			$h .= $form->close();

		$h .= '</div>';

		return $h;

	}

	/**
	 * Le PDF joint, à ouvrir ou à retirer, ou le bouton qui en joint un. C'est le seul nœud que le dépôt
	 * et le retrait renvoient.
	 */
	public static function getCharterFile(\structure\Structure $eStructure, Configuration $eConfiguration): string {

		$form = new \util\FormUi();

		$h = '<div id="amap-charter-file" class="flex-buttons">';

			if($eConfiguration['charterFile'] !== NULL) {

				$h .= '<a href="'.self::urlCharterFile($eStructure).'" data-ajax-download data-waiter class="btn btn-outline-primary">'.\Asset::icon('file-pdf').' '.encode(self::getCharterFilename($eStructure)).'</a>';
				$h .= '<a data-ajax="/amap/configuration:doDeleteCharterFile" post-amap="'.$eStructure['id'].'" data-confirm="'.s("Retirer le PDF joint à la charte ?").'" class="btn btn-outline-primary">'.\Asset::icon('x-lg').' '.s("Retirer").'</a>';

			} else {

				$h .= $form->fileButton('file', \Asset::icon('paperclip').' '.s("Joindre un PDF"), [
					'accept' => 'application/pdf',
					'data-url' => '/amap/configuration:doUploadCharterFile',
					'data-amap' => $eStructure['id'],
					'data-size-max' => \media\MediaSetting::MAX_ATTACHMENT_SIZE * 1024 * 1024,
					'data-size-error' => \media\AlertUi::getError('attachmentSize'),
					'onchange' => 'AmapConfiguration.uploadCharterFile(this)',
				]);

			}

		$h .= '</div>';

		return $h;

	}

	/**
	 * Le corps de la page publique de la charte, sous le bandeau du formulaire public : le texte, puis
	 * le PDF joint, chacun quand il existe. Le titre est à la vue, qui seule sait si la page est un
	 * onglet de Mon espace.
	 */
	public function getCharter(\structure\Structure $eStructure, Configuration $eConfiguration): string {

		$h = '';

		if($eConfiguration['charter'] !== NULL) {
			$h .= new \editor\EditorUi()->value($eConfiguration['charter']);
		}

		if($eConfiguration['charterFile'] !== NULL) {
			$h .= '<div class="mt-2">';
				$h .= '<a href="'.self::urlCharterFile($eStructure).'" data-ajax-download data-waiter class="btn btn-outline-primary">'.\Asset::icon('file-pdf').' '.s("Télécharger le PDF joint").'</a>';
			$h .= '</div>';
		}

		return $h;

	}

	/**
	 * Combien de foyers le collectif peut servir.
	 *
	 * La capacité informe et n'interdit pas : le bureau peut accepter une demande au-delà, et la pesée
	 * du panneau le lui dit. Un verrou demanderait un moyen de le forcer, donc un second geste et un
	 * second message.
	 */
	private function getFormCapacityForm(Configuration $eConfiguration): string {

		$form = new \util\FormUi();

		$h = $form->openAjax('/amap/configuration:doUpdateFormCapacity', ['id' => 'amap-configuration-form-capacity']);

			$h .= $form->hidden('amap', $eConfiguration['amap']);

			// Le libellé prend le nom d'une rangée : la capacité se range dans la même carte que les
			// interrupteurs.
			$h .= $form->dynamicGroup($eConfiguration, 'formCapacity', function(\PropertyDescriber $d) {
				$d->label = '<span class="util-deck-row-name">'.$d->label.'</span>';
				$d->append = fn(\util\FormUi $form) => $form->submit(s("Enregistrer"), ['class' => 'btn btn-outline-primary']);
			});

		$h .= $form->close();

		return $h;

	}

	/** Même forme que la capacité, dans la même carte : un nombre et son « Enregistrer ». */
	private function getFormConfirmDaysForm(Configuration $eConfiguration): string {

		$form = new \util\FormUi();

		$h = $form->openAjax('/amap/configuration:doUpdateFormConfirmDays', ['id' => 'amap-configuration-form-confirm-days']);

			$h .= $form->hidden('amap', $eConfiguration['amap']);

			$h .= $form->dynamicGroup($eConfiguration, 'formConfirmDays', function(\PropertyDescriber $d) {
				$d->label = '<span class="util-deck-row-name">'.$d->label.'</span>';
				$d->unit = s("jours");
				$d->append = fn(\util\FormUi $form) => $form->submit(s("Enregistrer"), ['class' => 'btn btn-outline-primary']);
			});

		$h .= $form->close();

		return $h;

	}

	/**
	 * La page des réglages des permanences : trois cartes, chacune avec son formulaire et son
	 * « Enregistrer ». Chaque bouton ne renvoie que sa carte (`view/configuration.v.php`), donc la saisie
	 * qu'on n'a pas encore enregistrée dans les deux autres survit à l'envoi.
	 */
	public function getDutyPage(Configuration $eConfiguration, array $duties, \Collection $cPointDuty, string $fingerprint, int $upcomingDistributions, int $upcomingDuties): string {

		return new \util\FormUi()->cards([
			[
				'title' => s("Les postes de permanence"),
				'content' => $this->getDutyListForm($eConfiguration, $duties, $cPointDuty, $fingerprint, $upcomingDistributions, $upcomingDuties)
			],
			[
				'title' => s("L'inscription aux postes"),
				'content' => $this->getDutySignupForm($eConfiguration)
			],
			[
				'title' => s("Les envois automatiques"),
				'content' => $this->getDutyEmailsForm($eConfiguration)
			]
		]);

	}

	/**
	 * La liste des postes du collectif, son report facultatif sur la saison à venir, et son propre
	 * « Enregistrer ».
	 *
	 * La case n'est cochée que quand elle ne remplacerait rien, et elle ne se rend pas du tout quand la
	 * saison n'a plus de date.
	 *
	 * La feuille et le script se posent ici et non dans le constructeur : celui-ci sert aussi le
	 * panneau du calendrier, la cotisation et les fonctionnalités, et une feuille de package y resterait
	 * chargée sur tous les écrans de réglages traversés en navigation ajax. Ils suivent cette liste, et
	 * elle seule : le script n'ajoute et ne retire que ses lignes.
	 *
	 * `#amap-duty-list` enveloppe tout ce que la méthode rend, sans le titre de la carte, que `cards()`
	 * pose autour : c'est le seul nœud que son « Enregistrer » renvoie, et la réponse doit rendre ce
	 * nœud à l'identique de la page.
	 *
	 * Une AMAP de plusieurs points range ses postes dans un cadre par point (`$cPointDuty`, G11-11),
	 * chacun avec son « Ajouter un poste » : changer un poste de point, c'est le retirer d'un cadre et
	 * l'ajouter dans un autre. Une AMAP d'un seul point garde une liste sans cadre, `$duties` telle
	 * quelle, ses lignes ne portant aucun point.
	 */
	public function getDutyListForm(Configuration $eConfiguration, array $duties, \Collection $cPointDuty, string $fingerprint, int $upcomingDistributions, int $upcomingDuties): string {

		\Asset::css('amap', 'duty.css');
		\Asset::js('amap', 'duty.js');

		$form = new \util\FormUi();

		$h = '<div id="amap-duty-list">';

			$h .= $form->openAjax('/amap/configuration:doUpdateDuties');

				$h .= $form->hidden('amap', $eConfiguration['amap']);

				// La liste que cette page montre, qu'un autre membre du bureau a pu changer avant l'envoi
				// (`DutyLib::getFingerprint()`).
				$h .= $form->hidden('fingerprint', $fingerprint);

				$index = 0;
				$groups = '';

				if($cPointDuty->count() > 1) {

					foreach($cPointDuty as $ePointDuty) {

						$lines = '';

						foreach($ePointDuty['duties'] as $duty) {
							$lines .= self::getDutyLine($form, $index++, $duty['name'], $duty['places'], $ePointDuty['id']);
						}

						$groups .= $form->rubricFieldset(
							self::getDutyPointLegend($ePointDuty),
							self::getDutyGroup($form, $lines, $ePointDuty['id']),
							attributes: ['class' => 'amap-duty-group']
						);

					}

				} else {

					$lines = '';

					foreach($duties as $duty) {
						$lines .= self::getDutyLine($form, $index++, $duty['name'], $duty['places']);
					}

					// Une liste vide s'ouvre sur une ligne : un formulaire sans aucun champ n'annonce pas ce
					// qu'il attend. Une AMAP de plusieurs points n'en ouvre aucune, la ligne ne sachant à quel
					// cadre se ranger, et chaque cadre porte son « Ajouter un poste ».
					if($index === 0) {
						$lines .= self::getDutyLine($form, $index++, NULL, 1);
					}

					$groups .= '<div class="amap-duty-group">'.self::getDutyGroup($form, $lines, NULL).'</div>';

				}

				// L'index et le plafond vivent sur la liste et non sur un bouton : les boutons d'ajout, un
				// par point, puisent dans le même compteur, et le plafond compte toutes les lignes.
				$h .= '<div id="amap-duty-lines" data-index="'.$index.'" data-limit="'.Duty::LIMIT.'">';
					$h .= $groups;
				$h .= '</div>';

				// ⚠️ Le report aligne **toutes** les distributions à venir sur cette liste, retraits compris,
				// et écrase donc une correction faite date par date (arbitrage du 2026-09-21). C'est le
				// libellé de la case qui l'annonce, jamais une légende sous le formulaire ; et le geste
				// destructeur ne se propose jamais coché quand il a quelque chose à détruire.
				//
				// `mt-1` sépare le geste — la case et le bouton, collés — de la liste qu'il enregistre. Sans
				// cet écart, la case se lit comme une ligne de la liste plutôt que comme l'option de l'envoi.
				if($upcomingDistributions > 0) {

					$h .= $form->group(
						content: $form->checkbox('report', 1, [
							'checked' => ($upcomingDuties === 0),
							'callbackLabel' => fn($input) => $input.' '.p(
								"Remplacer les postes de la distribution à venir",
								"Remplacer les postes des {value} distributions à venir",
								$upcomingDistributions
							)
						]),
						attributes: ['class' => 'mt-1']
					);

				}

				$h .= $form->group(content: $form->submit(s("Enregistrer")));

			$h .= $form->close();

			// Le gabarit que le script clone vit à côté du formulaire : le balisage d'une ligne reste au même
			// endroit que celui des lignes déjà posées, et la même méthode les rend toutes.
			$h .= '<template id="amap-duty-template">'.self::getDutyLine($form, '{index}', NULL, 1, ($cPointDuty->count() > 1) ? '{point}' : NULL).'</template>';

		$h .= '</div>';

		return $h;

	}

	public function getDutySignupForm(Configuration $eConfiguration): string {

		$form = new \util\FormUi();

		$h = $form->openAjax('/amap/configuration:doUpdateDutySettings');

			$h .= $form->hidden('amap', $eConfiguration['amap']);

			$h .= $form->dynamicGroups($eConfiguration, ['dutyMode', 'dutySignupDays']);

			// Les permanences exigées suivent la charte, qui les demande (`Configuration::getDutiesRequired()`).
			if($eConfiguration->hasFeature('charter')) {
				$h .= $form->dynamicGroup($eConfiguration, 'dutiesRequired');
			}

			$h .= $form->group(content: $form->submit(s("Enregistrer")));

		$h .= $form->close();

		return $h;

	}

	/**
	 * L'alerte au bureau, et son propre « Enregistrer ». Le rappel aux inscrits est parti avec les
	 * autres rappels aux adhérents, sur la page qui les réunit (G9-31, H8).
	 */
	public function getDutyEmailsForm(Configuration $eConfiguration): string {

		$form = new \util\FormUi();

		$h = $form->openAjax('/amap/configuration:doUpdateDutyEmails');

			$h .= $form->hidden('amap', $eConfiguration['amap']);

			$h .= $form->dynamicGroups($eConfiguration, ['dutyAlertDays']);

			$h .= $form->group(content: $form->submit(s("Enregistrer")));

		$h .= $form->close();

		return $h;

	}

	/**
	 * Les rappels que l'AMAP envoie à ses adhérents (G9-31, planche glacon-9 thème 12). Celui de la
	 * permanence ne paraît que si l'AMAP a des permanences, les deux autres que rappels allumés.
	 *
	 * @param \Collection $cProducerLate les producteurs qui annoncent leur contenu après l'e-mail de la distribution (`ProducerLib::getByAmapAnnouncingAfter()`)
	 */
	public function getRemindForm(Configuration $eConfiguration, \Collection $cProducerLate): string {

		$form = new \util\FormUi();

		$h = $form->openAjax('/amap/configuration:doUpdateRemind');

			$h .= $form->hidden('amap', $eConfiguration['amap']);

			if($eConfiguration->hasFeature('duties')) {
				$h .= $form->dynamicGroup($eConfiguration, 'dutyRemindDays');
			}

			if($eConfiguration->hasFeature('remind')) {

				$h .= $form->dynamicGroup($eConfiguration, 'remindDistributionDays', function(\PropertyDescriber $d) use ($cProducerLate) {
					$d->after = self::getRemindLate($cProducerLate);
				});

				$h .= $form->dynamicGroup($eConfiguration, 'remindPaymentDays');

			}

			$h .= $form->group(content: $form->submit(s("Enregistrer")));

		$h .= $form->close();

		return $h;

	}

	/**
	 * Sous le délai de l'e-mail de la distribution, une phrase par producteur dont le contenu s'annonce
	 * après l'envoi : le bureau qui règle le délai voit qui restera hors de l'e-mail. L'enveloppe reste
	 * quand il n'y en a aucun, l'enregistrement du délai la remplaçant sur place.
	 */
	public static function getRemindLate(\Collection $cProducerLate): string {

		$h = '<div id="amap-remind-late">';

			foreach($cProducerLate as $eProducer) {

				$h .= \util\FormUi::info(p(
					"{producer} annonce le contenu de ses livraisons {value} jour avant la distribution, après cet envoi. Ses adhérents le liront dans leur espace, pas dans l'e-mail.",
					"{producer} annonce le contenu de ses livraisons {value} jours avant la distribution, après cet envoi. Ses adhérents le liront dans leur espace, pas dans l'e-mail.",
					$eProducer['contentAnnouncedDays'],
					['producer' => '<b>'.encode($eProducer['producer']['name']).'</b>']
				));

			}

		$h .= '</div>';

		return $h;

	}

	/**
	 * Une ligne de la liste. Les deux champs portent l'index dans leur nom (`name[0]`, `places[0]`), ce
	 * que `buildIndex()` attend et ce qui rattache un refus à sa ligne par `data-wrapper`.
	 *
	 * L'effectif porte son intitulé devant lui, et la ligne ne se lit plus comme une phrase : « pour »
	 * suivi d'un champ ne peut accorder ni « personne » ni « personnes », la valeur changeant sous les
	 * doigts, et toute ligne neuve s'ouvrait donc sur « pour 1 personnes ». C'est aussi le mot du libellé
	 * des deux panneaux d'une date, pour que la même chose se nomme pareil aux trois endroits.
	 *
	 * Les deux champs portent une classe du lot parce que `duty.css` les replie sur deux rangs sous
	 * 575 px, où l'intitulé prendrait sinon autant de place que le nom du poste.
	 */
	protected static function getDutyLine(\util\FormUi $form, string|int $index, ?string $name, ?int $places, string|int|null $point = NULL): string {

		$fields = '';

		// Le point voyage caché : la ligne le tient du cadre où elle se trouve, et n'en change qu'en
		// changeant de cadre.
		if($point !== NULL) {
			$fields .= $form->hidden('point['.$index.']', $point);
		}

		// Le nom à l'ouverture voyage caché aussi : c'est lui qui distingue une ligne renommée, dont les
		// postes à venir prennent le nouveau nom, d'une ligne retirée puis d'une ligne ajoutée
		// (`DutyLib::getRenames()`). Une ligne neuve n'en a pas.
		if($name !== NULL) {
			$fields .= $form->hidden('previous['.$index.']', $name);
		}

		$fields .= $form->text('name['.$index.']', $name, ['placeholder' => s("Nom du poste"), 'class' => 'amap-duty-name']);
		$fields .= $form->addon(s("Personnes attendues"));
		$fields .= $form->number('places['.$index.']', $places, ['min' => 1, 'class' => 'amap-duty-places']);
		$fields .= '<a class="btn btn-only-icon btn-outline-danger amap-duty-remove">'.\Asset::icon('x-lg').'</a>';

		return '<div class="amap-duty-line">'
			.$form->group(
				content: $form->inputGroup($fields),
				attributes: ['data-wrapper' => 'name['.$index.'] places['.$index.'] point['.$index.']']
			)
			.'</div>';

	}

	/**
	 * Les lignes d'un cadre et son « Ajouter un poste », qui ajoute dans ce cadre (`data-point`).
	 *
	 * `onrender` et non un appel en fin de fichier : la page arrive par ajax, donc ni `DOMContentLoaded`
	 * ni `navigation.wakeup` ne se redéclenchent. Sans lui, une liste déjà au plafond montre un bouton
	 * que le serveur refusera.
	 */
	protected static function getDutyGroup(\util\FormUi $form, string $lines, ?int $point): string {

		$h = '<div class="amap-duty-group-lines">'.$lines.'</div>';

		$h .= $form->group(
			content: '<a class="btn btn-outline-primary amap-duty-add" onrender="AmapDuty.refresh()" data-point="'.$point.'">'.\Asset::icon('plus-circle').' '.s("Ajouter un poste").'</a>'
		);

		return $h;

	}

	/** Le nom du point et ses heures, insécables (`duty.css`) : à 360 px, « de 18:00 à 20:00 » ne se coupe pas. */
	protected static function getDutyPointLegend(\shop\Point $ePoint): string {

		$slot = DistributionUi::getSlotLine($ePoint['slotStart'], $ePoint['slotEnd']);

		$h = encode($ePoint['name']);

		if($slot !== NULL) {
			$h .= ' · <span class="amap-duty-slot">'.$slot.'</span>';
		}

		return $h;

	}

	public function getMembershipMail(Membership $eMembershipExample, \mail\Customize $eCustomize): string {

		$eConfiguration = $eMembershipExample['eConfiguration'];
		$eStructure = $eConfiguration['amap'];

		[$title, , $html] = MembershipUi::getRenewMail($eMembershipExample, $eCustomize);

		$h = \main\DesignUi::getTitle(
			'h3',
			s("Relance des adhérents par e-mail"),
			'<div>'.
				'<a href="/mail/customize:create?structure='.$eStructure['id'].'&type='.Membership::CUSTOMIZE_RENEW.'" class="btn btn-outline-primary">'.s("Personnaliser l'e-mail").'</a>'.
				($eCustomize->notEmpty() ? ' <a data-ajax="/mail/customize:doDelete" post-id="'.$eCustomize['id'].'" data-confirm="'.s("Revenir sur le titre et le contenu par défaut ?").'" class="btn btn-outline-primary">'.s("Réinitialiser").'</a>' : '').
			'</div>',
			'mt-2'
		);

		$h .= '<div class="mb-2">';

			$h .= \main\DesignUi::getCallout('info', p("L'adhérent reçoit cet e-mail {value} jour avant la fin de son adhésion.", "L'adhérent reçoit cet e-mail {value} jours avant la fin de son adhésion.", $eConfiguration['emailMembershipDays']));

			$h .= new \mail\CustomizeUi()->getMailExample($title, $html);

		$h .= '</div>';

		return $h;

	}

	/**
	 * @param array<string, \Element> $examples l'exemple de chaque e-mail dont le rappel est allumé (`RemindLib::getExamples()`)
	 * @param \Collection $cCustomize les personnalisations de la structure, par clé
	 */
	public function getRemindMails(array $examples, \Collection $cCustomize): string {

		$h = '<div id="amap-remind-mails">';

		foreach($examples as $type => $e) {
			$h .= $this->getRemindMail($type, $e, $cCustomize->offsetExists($type) ? $cCustomize[$type] : new \mail\Customize());
		}

		$h .= '</div>';

		return $h;

	}

	/**
	 * Un e-mail de la page Rappels aux adhérents, sous le formulaire : sa personnalisation et son
	 * aperçu. L'aperçu se rend sans pied : les liens de désinscription n'existent qu'à l'envoi.
	 */
	protected function getRemindMail(string $type, \Element $e, \mail\Customize $eCustomize): string {

		$eConfiguration = $e['eConfiguration'];
		$eStructure = $eConfiguration['amap'];

		[$title, , $html] = MailUi::getCustomizedRemindMail($type, $e, $eCustomize);

		$h = \main\DesignUi::getTitle(
			'h3',
			match($type) {
				Configuration::CUSTOMIZE_REMIND_DISTRIBUTION => s("L'e-mail de la distribution"),
				Configuration::CUSTOMIZE_REMIND_PAYMENT => s("Ce qui reste à régler par e-mail"),
				Configuration::CUSTOMIZE_REMIND_UNPAID => s("La relance des impayés par e-mail"),
				Configuration::CUSTOMIZE_REMIND_DUTY => s("Le rappel de permanence par e-mail")
			},
			'<div>'.
				'<a href="/mail/customize:create?structure='.$eStructure['id'].'&type='.$type.'" class="btn btn-outline-primary">'.s("Personnaliser l'e-mail").'</a>'.
				($eCustomize->notEmpty() ? ' <a data-ajax="/mail/customize:doDelete" post-id="'.$eCustomize['id'].'" data-confirm="'.s("Revenir sur le titre et le contenu par défaut ?").'" class="btn btn-outline-primary">'.s("Réinitialiser").'</a>' : '').
			'</div>',
			'mt-2'
		);

		$h .= '<div class="mb-2">';

			$h .= \main\DesignUi::getCallout(
				'info',
				match($type) {
					Configuration::CUSTOMIZE_REMIND_DISTRIBUTION => p("Chaque adhérent qui a une livraison à la distribution, ou qui peut encore y commander, reçoit cet e-mail {value} jour avant.", "Chaque adhérent qui a une livraison à la distribution, ou qui peut encore y commander, reçoit cet e-mail {value} jours avant.", $eConfiguration['remindDistributionDays']),
					Configuration::CUSTOMIZE_REMIND_PAYMENT => p("Chaque adhérent qui a un règlement attendu reçoit cet e-mail {value} jour avant la distribution.", "Chaque adhérent qui a un règlement attendu reçoit cet e-mail {value} jours avant la distribution.", $eConfiguration['remindPaymentDays']),
					Configuration::CUSTOMIZE_REMIND_UNPAID => s("Chaque adhérent dont un règlement n'est pas encore arrivé reçoit cet e-mail une semaine après la distribution."),
					Configuration::CUSTOMIZE_REMIND_DUTY => p("Chaque personne inscrite à une permanence reçoit cet e-mail {value} jour avant la distribution.", "Chaque personne inscrite à une permanence reçoit cet e-mail {value} jours avant la distribution.", $eConfiguration['dutyRemindDays'])
				}
			);

			$h .= new \mail\CustomizeUi()->getMailExample($title, $html);

		$h .= '</div>';

		return $h;

	}

	/**
	 * Une borne de la fenêtre de commande, en une ligne : « [7] jours avant, le jeudi à [08:00] », ou
	 * « [0] le jour même, à [08:00] ». `$bound` vaut `orderStart` ou `orderEnd`, préfixe des trois
	 * propriétés qu'elle lit.
	 */
	public static function getWindowField(\util\FormUi $form, Configuration $eConfiguration, string $bound): string {

		$weekday = $eConfiguration[$bound.'Weekday'];

		if($eConfiguration[$bound.'Days'] === 0) {
			$label = self::getWindowLabel(NULL, 0);
		} else {
			$label = self::getWindowLabel(($weekday === NULL) ? NULL : lcfirst(\util\DateUi::getDayName($weekday)));
		}

		// La colonne rend « 08:00:00 », que Firefox affiche avec ses secondes.
		return $form->inputGroup(
			$form->number($bound.'Days', $eConfiguration[$bound.'Days'], ['min' => 0]).
			$form->addon($label).
			$form->time($bound.'Time', ($eConfiguration[$bound.'Time'] === NULL) ? NULL : substr($eConfiguration[$bound.'Time'], 0, 5))
		);

	}

	/**
	 * L'addon d'une borne : « jours avant, le jeudi à », ou « jours avant la distribution, à » tant
	 * que le jour de distribution ou le nombre de jours manque, pour ne jamais lire « le  à ».
	 *
	 * À côté d'un champ, le nombre change à chaque frappe et « jours » ne s'accorde pas. Une phrase
	 * qui écrit le nombre en clair le passe dans `$days`, que `p()` accorde et place devant. À 0 jour,
	 * la borne tombe le jour de la distribution, et l'addon le dit sans nombre ni nom de jour : « le jour
	 * même, à ».
	 */
	public static function getWindowLabel(?string $day, ?int $days = NULL): string {

		if($days === 0) {
			return s("le jour même, à");
		}

		if($days === NULL) {
			return ($day === NULL)
				? s("jours avant la distribution, à")
				: s("jours avant, le {day} à", ['day' => '<b>'.$day.'</b>']);
		}

		return ($day === NULL)
			? p("{value} jour avant la distribution, à", "{value} jours avant la distribution, à", $days)
			: p("{value} jour avant, le {day} à", "{value} jours avant, le {day} à", $days, ['day' => '<b>'.$day.'</b>']);

	}

	// La section de la personne en tête de Paramètres : son rôle seul, sans geste (voir `getSettings()`).
	protected function getParticipation(\structure\Structure $eStructure, \structure\Member $eMember): string {

		$h = \main\DesignUi::getTitle('h2', s("Ma participation"));

		$h .= '<div class="util-block">';
			$h .= '<p class="font-sm">'.\structure\StructureAmapUi::getMemberRole($eStructure, $eMember).'</p>';
		$h .= '</div>';

		return $h;

	}

	/**
	 * Paramètres, une seule page en sections : la participation de la personne, puis l'AMAP, ses
	 * distributions, l'adhésion. Chaque section de réglages pose ses cartes-liens sur deux colonnes,
	 * puis ses cartes à rangées sur une, une rangée par réglage avec sa valeur, qui mène à l'écran où
	 * il se change (décidé le 2026-10-17, « A avec toutes les cartes sur la même page séparées par un
	 * titre »).
	 *
	 * La participation ne porte que le rôle : on n'entre dans une AMAP et on n'en sort que par le
	 * bureau, donc aucun geste ne l'accompagne.
	 *
	 * Les deux grilles d'une section vivent dans une troisième : l'écart entre elles est celui des
	 * cartes.
	 */
	public function getSettings(\structure\Structure $eStructure, \structure\Member $eMember, Configuration $eConfiguration, \Collection $cPoint, int $admins, int $adminInvites, array $startDone, bool $help = FALSE): string {

		$h = $this->getParticipation($eStructure, $eMember);

		$h .= \main\DesignUi::getTitle('h2', s("L'AMAP"), class: 'mt-2');

		$h .= '<div class="util-cards util-cards-2">';

			$h .= \main\DesignUi::getDeckEntry(\structure\StructureUi::urlStructureGeneral($eStructure), 'house', 'amap', s("Le profil"), s("Le logo, le nom et l'adresse e-mail de l'AMAP"), edit: TRUE);

			if($eConfiguration->assertStart() and in_array(FALSE, $startDone, TRUE)) {
				$h .= self::getStartCard($eStructure, $eConfiguration, $startDone);
			}

			$h .= \main\DesignUi::getDeckEntry(\structure\StructureUi::urlStructureTeam($eStructure), 'person-gear', 'amap', s("Le bureau"), self::getAdminState($admins, $adminInvites));
			$h .= \main\DesignUi::getDeckEntry('/structure/configuration:updateEmail?id='.$eStructure->conf()['id'], 'envelope', 'amap', s("Les e-mails"), s("Le bandeau, la signature et l'heure d'envoi des messages aux adhérents"), edit: TRUE);

			if($eStructure->acceptImportExport()) {
				$h .= \main\DesignUi::getDeckEntry(\structure\StructureUi::urlDataCustomers($eStructure), 'download', 'amap', s("Les adhérents"), s("Importer ou exporter la liste"));
			}

		$h .= '</div>';

		$h .= \main\DesignUi::getTitle('h2', s("Distributions"), class: 'mt-2');

		$h .= '<div class="util-cards">';

			$h .= '<div class="util-cards util-cards-2">';
				$h .= \main\DesignUi::getDeckEntry('/shop/point:manage?structure='.$eStructure['id'], 'geo-alt', 'amap', s("Les points de retrait"), self::getPointsState($cPoint));
			$h .= '</div>';

			$h .= '<div class="util-cards">';
				$h .= self::getCalendarCard($eConfiguration);
				$h .= self::getFeature($eConfiguration, 'shop');
				$h .= self::getFeature($eConfiguration, 'duties');
				$h .= self::getFeature($eConfiguration, 'remind');
			$h .= '</div>';

		$h .= '</div>';

		$h .= \main\DesignUi::getTitle('h2', s("Adhésion"), class: 'mt-2');

		$h .= '<div class="util-cards">';
			$h .= self::getFeature($eConfiguration, 'membership');
			$h .= self::getFeature($eConfiguration, 'form');
			$h .= self::getFeature($eConfiguration, 'charter');
		$h .= '</div>';

		$h .= \main\DesignUi::getTitle('h2', HelpUi::getTitle(s("Fermeture de l'AMAP"), 'close', $help), class: 'mt-2');

		// Une AMAP fermée ne se ferme pas une seconde fois : la section dit ce qui la retient encore.
		if($eStructure->acceptClose()) {
			$h .= new \structure\StructureUi()->getCloseButtons($eStructure);
		} else {
			$h .= \structure\StructureAmapUi::getClosedLine($eStructure);
		}

		return $h;

	}

	/**
	 * La mise en route, tant qu'une étape reste à faire. Sans étape remise à plus tard, le bloc est
	 * déjà sur le tableau de bord et la carte y mène ; avec une étape remise, elle les ramène d'abord
	 * (`doResumeStart`), puis y mène.
	 *
	 * @param array<string, bool> $startDone `StartLib::getDone()`
	 */
	protected static function getStartCard(\structure\Structure $eStructure, Configuration $eConfiguration, array $startDone): string {

		$title = s("La mise en route");
		$text = p("{value} étape faite sur {total}", "{value} étapes faites sur {total}", count(array_filter($startDone)), ['total' => count($startDone)]);

		if($eConfiguration['startPostponed'] === []) {
			return \main\DesignUi::getDeckEntry(\structure\StructureUi::urlAmapDashboard($eStructure), 'flag', 'amap', $title, $text);
		}

		$h = '<a data-ajax="/amap/configuration:doResumeStart" post-amap="'.$eStructure['id'].'" class="util-deck">';
			$h .= \main\DesignUi::getDeckHead('flag', 'amap', $title, $text, 'chevron-right');
		$h .= '</a>';

		return $h;

	}

	protected static function getAdminState(int $admins, int $adminInvites): string {

		$state = p("{value} administrateur", "{value} administrateurs", $admins);

		if($adminInvites > 0) {
			$state = s("{admins}, {invites}", [
				'admins' => $state,
				'invites' => p("{value} invitation en attente", "{value} invitations en attente", $adminInvites)
			]);
		}

		return $state;

	}

	protected static function getPointsState(\Collection $cPoint): string {

		if($cPoint->empty()) {
			return s("Aucun point de retrait");
		}

		return SubscriptionPaymentUi::getList($cPoint->makeArray(fn(\shop\Point $ePoint) => encode($ePoint['name'])));

	}

	/**
	 * Le calendrier de l'AMAP : le jour de distribution, et la fenêtre de commande quand une commande
	 * par date la lit sans la boutique en ligne. Boutique allumée, la fenêtre reste la première rangée
	 * de la carte de la boutique, qui ouvre et ferme à ses bornes (`getFeatureSettings()`) : elle ne
	 * se montre qu'à un endroit à la fois. Sans phrase sous le titre, les rangées disant tout.
	 */
	public static function getCalendarCard(Configuration $eConfiguration): string {

		$eStructure = $eConfiguration['amap'];

		$rows = [
			[self::urlUpdate($eStructure), s("Le jour de distribution"), self::getCalendarState($eConfiguration)],
		];

		if($eConfiguration->hasFeature('shop') === FALSE and $eConfiguration->acceptUpdateWindow()) {
			$rows[] = [self::urlWindow($eStructure), s("La prise des commandes"), self::getWindowState($eConfiguration)];
		}

		return self::getSettingCard(self::getCalendarCardId(), 'calendar3', s("Le calendrier"), '', $rows);

	}

	public static function getCalendarCardId(): string {
		return 'amap-calendar';
	}

	/** « Le mercredi », ou le jour à choisir tant que l'AMAP n'en a pas. */
	protected static function getCalendarState(Configuration $eConfiguration): string {

		if($eConfiguration['day'] === NULL) {
			return s("Jour de distribution à choisir");
		}

		return s("Le {day}", ['day' => lcfirst(\util\DateUi::getDayName(Configuration::WEEKDAYS[$eConfiguration['day']]))]);

	}

	/**
	 * Les libellés ne sont pas ceux du describer de `outOfStock` (`ShopUi::p()`), qui parle aux clients d'une ferme :
	 * l'AMAP vend à ses adhérents, et la rangée dit l'état au pluriel, là où le panneau propose un choix.
	 */
	protected static function getOutOfStockState(\shop\Shop $eShop): string {

		return match($eShop['outOfStock']) {
			\shop\Shop::SHOW => s("Montrés aux adhérents avec la mention <i>Rupture de stock</i>"),
			\shop\Shop::HIDE => s("Cachés aux adhérents")
		};

	}

	public static function getFeatureId(string $feature): string {
		return 'amap-feature-'.$feature;
	}

	/**
	 * Une fonctionnalité, sa carte et son interrupteur, la forme de `StructureCommunityUi::getFeatures()`.
	 * Allumée sur Paramètres, elle déroule ses réglages sous sa tête, une rangée chacun.
	 *
	 * La carte porte son propre identifiant : c'est le seul nœud que son interrupteur renvoie.
	 *
	 * Prévenir le bureau d'une demande se règle par un oui ou non, au geste, comme sur l'écran du
	 * formulaire, et non par une rangée qui y mène.
	 */
	public static function getFeature(Configuration $eConfiguration, string $feature): string {

		[$icon, $title, $text] = self::getFeatureLabels()[$feature];

		$active = $eConfiguration->hasFeature($feature);
		$h = '<div id="'.self::getFeatureId($feature).'" class="util-deck'.($active ? ' util-deck-open' : '').'">';
			$h .= \main\DesignUi::getDeckHead($icon, $active ? 'active' : 'inactive', $title, $text, aside: self::getShopClosed($eConfiguration, $feature).self::getFeatureSwitch($eConfiguration, $feature));
			if($active) {
				$h .= '<div class="util-deck-fold">';
					$h .= self::getSettingRows(self::getFeatureSettings($eConfiguration, $feature));
					if($feature === 'form') {
						$h .= self::getFormEmailRow($eConfiguration);
					}
				$h .= '</div>';
			}
		$h .= '</div>';

		return $h;

	}

	protected static function getCharterState(Configuration $eConfiguration): string {

		if($eConfiguration['charter'] !== NULL and $eConfiguration['charterFile'] !== NULL) {
			return s("Un texte et un PDF");
		} else if($eConfiguration['charter'] !== NULL) {
			return s("Un texte");
		} else if($eConfiguration['charterFile'] !== NULL) {
			return s("Un PDF");
		} else {
			return s("À rédiger");
		}

	}

	/** Une carte sans interrupteur, ouverte sur ses rangées. */
	protected static function getSettingCard(string $id, string $icon, string $title, string $text, array $rows): string {

		$h = '<div id="'.$id.'" class="util-deck util-deck-open">';
			$h .= \main\DesignUi::getDeckHead($icon, 'amap', $title, $text);
			$h .= '<div class="util-deck-fold">'.self::getSettingRows($rows).'</div>';
		$h .= '</div>';

		return $h;

	}

	/**
	 * Une rangée par réglage, qui mène à l'écran où il se change. La valeur va sous le nom, dans la
	 * même cellule : rangée à droite, elle ne laisserait au nom que quelques lettres à 360 px. Le nom
	 * s'écrit donc dans un `div`, qu'un `p` ne peut pas quitter pour un `span`.
	 *
	 * @param list<array{0: string, 1: string, 2: string}> $rows
	 */
	protected static function getSettingRows(array $rows): string {

		$h = '';

		foreach($rows as [$url, $label, $value]) {
			$h .= '<a href="'.$url.'" class="util-deck-row">';
				$h .= '<div class="util-deck-row-name">'.$label.'<p class="color-muted">'.$value.'</p></div>';
				$h .= '<span class="util-deck-arrow">'.\Asset::icon('chevron-right').'</span>';
			$h .= '</a>';
		}

		return $h;

	}

	/**
	 * L'interrupteur d'une fonctionnalité, appliqué au geste.
	 *
	 * La confirmation ne se pose qu'à l'extinction, avec le texte des groupes : éteindre n'efface rien.
	 */
	public static function getFeatureSwitch(Configuration $eConfiguration, string $feature): string {

		$active = $eConfiguration->hasFeature($feature);

		$attributes = [
			'data-ajax' => '/amap/configuration:doUpdateFeatures',
			'post-amap' => $eConfiguration['amap']['id'],
			'post-feature' => $feature,
			'post-value' => $active ? 0 : 1,
		];

		if($active) {
			$attributes['data-confirm'] = s("Ce que vous avez déjà saisi reste en place, et vous le retrouverez si vous la rallumez. Continuer ?");
		}

		return \util\TextUi::switch($attributes, $active, textOn: s("Oui"), textOff: s("Non"));

	}

	/**
	 * Une boutique allumée peut être fermée pour l'instant, depuis l'écran de la boutique : l'interrupteur
	 * dit la fonctionnalité, cette pastille dit la fermeture, sous la forme de l'en-tête de la boutique
	 * (`shop\HeaderUi`). Le bureau la lit ici sans administrer aucune ferme.
	 */
	protected static function getShopClosed(Configuration $eConfiguration, string $feature): string {

		if(
			$feature !== 'shop' or
			$eConfiguration['eShop']->empty() or
			$eConfiguration['eShop']['status'] !== \shop\Shop::CLOSED
		) {
			return '';
		}

		return '<span class="btn btn-badge btn-sm btn-readonly badge badge-neutral badge-dot">'.s("Fermée").'</span> ';

	}

	/**
	 * Les réglages d'une fonctionnalité allumée, une rangée chacun : l'écran qui le change, son nom et
	 * sa valeur. Le rappel d'une permanence à qui la tient se change sur l'écran des rappels, avec les
	 * autres rappels aux adhérents, mais se lit ici, avec ce qui règle les permanences. Chaque
	 * fonctionnalité de `Configuration::FEATURES` a son entrée (`FeatureSentinelTest` les parcourt).
	 *
	 * Un rappel allumé dont le délai est vide se lit « Désactivé » : la rubrique est ouverte, et cet
	 * e-mail-là ne part pas, comme le rappel d'une permanence.
	 *
	 * Les permanences exigées se règlent sur l'écran des permanences mais se lisent dans la charte, qui
	 * les demande, et seulement permanences allumées (`Configuration::getDutiesRequired()`).
	 *
	 * Ce qui se compte ou se lit ailleurs que sur la ligne est préparé par la page
	 * (`configuration.p.php`) : `settings`, `orderStartWeekday`, `cMethodAccepted`.
	 *
	 * @return list<array{0: string, 1: string, 2: string}>
	 */
	protected static function getFeatureSettings(Configuration $eConfiguration, string $feature): array {

		$eStructure = $eConfiguration['amap'];

		return match($feature) {

			'duties' => [
				[self::urlDuty($eStructure), s("Les postes"), self::getDutiesState($eConfiguration['settings']['duties'])],
				[self::urlDuty($eStructure), s("L'inscription"), self::getDutySignupState($eConfiguration)],
				[self::urlRemind($eStructure), s("Le rappel aux adhérents de permanence"), self::getDaysBefore($eConfiguration['dutyRemindDays'], s("Désactivé"))],
				[self::urlDuty($eStructure), s("L'alerte au bureau"), self::getDaysBefore($eConfiguration['dutyAlertDays'], s("Désactivée"))],
			],

			'remind' => [
				[self::urlRemind($eStructure), s("L'e-mail de la distribution"), self::getDaysBefore($eConfiguration['remindDistributionDays'], s("Désactivé"))],
				[self::urlRemind($eStructure), s("Ce qui reste à régler"), self::getDaysBefore($eConfiguration['remindPaymentDays'], s("Désactivé"))],
			],

			'membership' => [
				[self::urlMembership($eStructure), s("Les tarifs"), ($eConfiguration['membershipPriceFrom'] === NULL) ? s("Montant à fixer") : mb_ucfirst(self::getMembershipPrices($eConfiguration['membershipPriceFrom'], $eConfiguration['membershipPriceTo']))],
				[self::urlMembership($eStructure), s("Le renouvellement"), self::getMembershipRenewState($eConfiguration)],
				...($eConfiguration->hasMembershipPrice() ? [
					[self::urlMembership($eStructure), s("Le règlement"), self::getMembershipPaidState($eConfiguration)]
				] : []),
				[self::urlMembership($eStructure), s("La relance par e-mail"), $eConfiguration['emailMembership'] ? p("{value} jour avant l'échéance", "{value} jours avant l'échéance", $eConfiguration['emailMembershipDays']) : s("Aucune")],
			],

			'shop' => [
				[self::urlWindow($eStructure), s("La prise des commandes"), self::getWindowState($eConfiguration)],
				...($eConfiguration['eShop']->notEmpty() ? [
					[self::urlOutOfStock($eConfiguration['eShop']), s("Les produits en rupture de stock"), self::getOutOfStockState($eConfiguration['eShop'])],
					[\shop\ShopUi::url($eConfiguration['eShop']), s("L'adresse de la boutique"), \shop\ShopUi::url($eConfiguration['eShop'])]
				] : []),
			],

			'form' => [
				[self::urlForm($eStructure), s("L'adresse du formulaire"), MembershipRequestUi::urlPublicAbsolute($eStructure)],
				[self::urlForm($eStructure), s("Le texte d'accueil"), ($eConfiguration['formWelcome'] === NULL) ? s("Aucun") : s("Un texte")],
				[self::urlForm($eStructure), s("Ce que le formulaire demande"), self::getFormFieldsState($eConfiguration)],
				[self::urlForm($eStructure), s("Le nombre maximum d'adhérents"), ($eConfiguration['formCapacity'] === NULL) ? s("Aucun maximum") : p("{value} adhérent", "{value} adhérents", $eConfiguration['formCapacity'])],
				[self::urlForm($eStructure), s("La validité du lien de confirmation"), p("{value} jour", "{value} jours", $eConfiguration['formConfirmDays'])],
			],

			'charter' => [
				[self::urlCharterSettings($eStructure), s("Le texte et le PDF"), self::getCharterState($eConfiguration)],
				...($eConfiguration->hasFeature('duties') ? [
					[self::urlDuty($eStructure), s("Les permanences exigées"), ($eConfiguration['dutiesRequired'] === NULL) ? s("Aucune") : s("{value} par adhérent et par an", $eConfiguration['dutiesRequired'])]
				] : []),
			],

		};

	}

	/**
	 * « Du jeudi 08:00 au lundi 23:00 », les jours étant ceux que le panneau affiche à côté de chaque
	 * délai (`getWindowLabel()`). Tant que le jour de distribution manque, la rangée compte les bornes
	 * en jours avant la distribution. Boutique éteinte, « Jusqu'au lundi 23:00 » : la rangée ne dit que
	 * ce que le panneau règle (`updateWindow()`).
	 */
	protected static function getWindowState(Configuration $eConfiguration): string {

		if($eConfiguration->hasFeature('shop') === FALSE) {
			return self::getWindowEndState($eConfiguration);
		}

		if(
			$eConfiguration['orderStartDays'] === NULL or
			$eConfiguration['orderEndDays'] === NULL
		) {
			return s("Période à fixer");
		}

		$start = self::getWindowBound($eConfiguration['orderStartWeekday'], $eConfiguration['orderStartTime']);
		$end = self::getWindowBound($eConfiguration['orderEndWeekday'], $eConfiguration['orderEndTime']);

		if(
			$start === NULL or
			$end === NULL
		) {
			return s("Entre {start} et {end} avant la distribution", [
				'start' => p("{value} jour", "{value} jours", $eConfiguration['orderStartDays']),
				'end' => p("{value} jour", "{value} jours", $eConfiguration['orderEndDays'])
			]);
		}

		return s("Du {start} au {end}", ['start' => $start, 'end' => $end]);

	}

	protected static function getWindowEndState(Configuration $eConfiguration): string {

		if($eConfiguration['orderEndDays'] === NULL) {
			return s("Période à fixer");
		}

		$end = self::getWindowBound($eConfiguration['orderEndWeekday'], $eConfiguration['orderEndTime']);

		if($end === NULL) {
			return p("Jusqu'à {value} jour avant la distribution", "Jusqu'à {value} jours avant la distribution", $eConfiguration['orderEndDays']);
		}

		return s("Jusqu'au {end}", ['end' => $end]);

	}

	/** La colonne rend « 08:00:00 », dont les secondes ne disent rien ici. */
	protected static function getWindowBound(?int $weekday, ?string $time): ?string {

		if(
			$weekday === NULL or
			$time === NULL
		) {
			return NULL;
		}

		return lcfirst(\util\DateUi::getDayName($weekday)).' '.substr($time, 0, 5);

	}

	protected static function getDaysBefore(?int $days, string $none): string {

		if($days === NULL) {
			return $none;
		}

		return p("{value} jour avant la distribution", "{value} jours avant la distribution", $days);

	}

	protected static function getDutiesState(array $setting): string {

		if($setting['posts'] === 0) {
			return s("Aucun poste");
		}

		return s("{posts}, {places} au total pour chaque distribution créée ensuite", [
			'posts' => p("{value} poste", "{value} postes", $setting['posts']),
			'places' => p("{value} place", "{value} places", $setting['places']),
		]);

	}

	protected static function getDutySignupState(Configuration $eConfiguration): string {

		$mode = self::p('dutyMode')->values[$eConfiguration['dutyMode']];

		if($eConfiguration['dutySignupDays'] === NULL) {
			return $mode;
		}

		return s("{mode}, jusqu'à {days}", ['mode' => $mode, 'days' => p("{value} jour avant la distribution", "{value} jours avant la distribution", $eConfiguration['dutySignupDays'])]);

	}

	protected static function getMembershipRenewState(Configuration $eConfiguration): string {

		if(
			$eConfiguration['membershipRenewAt'] === Configuration::FIXED_DATE and
			$eConfiguration['membershipRenewDate'] !== NULL
		) {
			return s("Chaque année le {date}", ['date' => \util\DateUi::textual($eConfiguration['membershipRenewDate'], \util\DateUi::DAY_MONTH)]);
		}

		return self::p('membershipRenewAt')->values[$eConfiguration['membershipRenewAt']];

	}

	/** « À la première distribution, chèque ou espèces », les moyens étant ceux que le formulaire public propose. */
	protected static function getMembershipPaidState(Configuration $eConfiguration): string {

		$paid = self::p('membershipPaidOn')->values[$eConfiguration['membershipPaidOn']];

		if($eConfiguration['cMethodAccepted']->empty()) {
			return $paid;
		}

		// Les moyens suivent le moment dans la même valeur
		$methods = $eConfiguration['cMethodAccepted']->makeArray(fn(\payment\Method $eMethod) => \payment\MethodUi::getNameInSentence($eMethod));

		return $paid.', '.SubscriptionPaymentUi::getList($methods, choice: TRUE);

	}

	protected static function getFormFieldsState(Configuration $eConfiguration): string {

		$names = MembershipRequestUi::getFieldNames();

		// Charte éteinte, sa case n'est pas demandée, comme sur l'écran du formulaire (`getFormForm()`).
		$fields = array_values(array_filter(array_keys($names), fn(string $field) => (
			in_array($field, $eConfiguration['formFields'], TRUE) and
			($field !== MembershipRequest::FIELD_CHARTER or $eConfiguration->hasFeature('charter'))
		)));

		if($fields === []) {
			return s("Aucune question en plus du nom et du contact");
		}

		return mb_ucfirst(SubscriptionPaymentUi::getList(array_map(fn(string $field) => $names[$field], $fields)));

	}

	/**
	 * L'icône, le nom et la description de chaque fonctionnalité, dans l'ordre de
	 * `Configuration::FEATURES` (`FeatureSentinelTest` compare les clés).
	 *
	 * @return array<string, array{0: string, 1: string, 2: string}>
	 */
	public static function getFeatureLabels(): array {

		return [
			'duties' => ['clipboard-check', s("Permanences"), s("Un planning par distribution, des postes à pourvoir et des rappels aux adhérents inscrits.")],
			'remind' => ['bell', s("Rappels aux adhérents"), s("Les e-mails envoyés aux adhérents avant chaque distribution.")],
			'membership' => ['receipt', s("Cotisation"), s("Le montant, la période, l'encaissement et le suivi des adhérents à jour.")],
			'form' => ['ui-checks', s("Formulaire d'adhésion"), s("Un formulaire en ligne pour rejoindre l'AMAP, avec les champs demandés, le règlement de la cotisation et la validation par les administrateurs.")],
			'charter' => ['journal-text', s("Charte"), s("Ce que l'adhérent lit et accepte en rejoignant l'AMAP.")],
			'shop' => ['shop', s("Boutique en ligne"), s("Une boutique où les adhérents achètent, à chaque distribution, des produits hors contrat que les producteurs y proposent.")],
		];

	}

	public static function p(string $property): \PropertyDescriber {

		$d = Configuration::model()->describer($property, [
			'day' => s("Jour de distribution"),
			'orderStartDays' => s("Début de prise des commandes"),
			'orderEndDays' => s("Fin de prise des commandes"),
			'membershipPer' => s("Une cotisation par"),
			'membershipRenewAt' => s("Renouvellement"),
			'membershipRenewDate' => s("Date de renouvellement"),
			'membershipPaidOn' => s("Se règle"),
			'membershipMethods' => s("Moyens acceptés"),
			'membershipCheckOrder' => s("Chèque à l'ordre de"),
			'membershipIban' => s("IBAN"),
			'membershipTransferLabel' => s("Libellé du virement"),
			'emailMembership' => s("Relancer l'adhérent par e-mail avant l'échéance"),
			'emailMembershipDays' => s("Délai de la relance"),
			'dutyMode' => s("Inscription aux postes"),
			'dutySignupDays' => s("Fermeture des inscriptions"),
			'dutiesRequired' => s("Permanences exigées par la charte"),
			'dutyRemindDays' => s("Sa permanence"),
			'dutyAlertDays' => s("Alerte au bureau"),
			'emailForm' => s("Prévenir le bureau par e-mail à chaque demande"),
			'remindDistributionDays' => s("L'e-mail de la distribution"),
			'remindPaymentDays' => s("Ce qui reste à régler"),
			'formCapacity' => s("Nombre maximum d'adhérents"),
			'formConfirmDays' => s("Validité du lien de confirmation"),
			'formWelcome' => s("Texte d'accueil"),
			'charter' => s("Texte de la charte"),
		]);

		switch($property) {

			case 'day' :
				$d->field = 'select';
				$d->values = array_map(fn(int $weekday) => \util\DateUi::getDayName($weekday), Configuration::WEEKDAYS);
				break;

			// Les deux champs d'une borne vivent dans un seul groupe, nommé pour les deux : un refus sur
			// l'un ou l'autre se pose sur lui, `data-wrapper` se lisant en liste. Le describer des heures
			// n'est jamais demandé, leur champ étant rendu ici. `dynamicField()` appelle la fermeture par
			// `Closure::call()`, qui rebase la portée : la classe est nommée, jamais `self::`.
			case 'orderStartDays' :
				$d->wrapper = 'orderStartDays orderStartTime';
				$d->field = fn(\util\FormUi $form, Configuration $e) => ConfigurationUi::getWindowField($form, $e, 'orderStart');
				break;

			case 'orderEndDays' :
				$d->wrapper = 'orderEndDays orderEndTime';
				$d->field = fn(\util\FormUi $form, Configuration $e) => ConfigurationUi::getWindowField($form, $e, 'orderEnd');
				break;

			// Sans tarif, rien ne se règle : les réglages du règlement se replient, et le script les rouvre
			// dès qu'une ligne de tarif se remplit. Le renouvellement et la relance restent, ils règlent
			// l'adhésion et non son montant.
			case 'membershipPer' :
				$d->group = fn(Configuration $e) => $e->hasMembershipPrice() ? [] : ['class' => 'hide'];
				$d->values = [
					Configuration::MEMBER => s("Adhérent"),
					Configuration::HOUSEHOLD => s("Ménage"),
				];
				break;

			case 'membershipPaidOn' :
				$d->group = fn(Configuration $e) => $e->hasMembershipPrice() ? [] : ['class' => 'hide'];
				$d->values = [
					Configuration::ACCEPTED => s("Une fois la demande acceptée"),
					Configuration::DISTRIBUTION => s("À la première distribution"),
				];
				break;

			case 'membershipMethods' :
				$d->group = fn(Configuration $e) => $e->hasMembershipPrice() ? [] : ['class' => 'hide'];
				$d->field = function(\util\FormUi $form, Configuration $e): string {

					$values = [];

					foreach($e['cPaymentMethodAvailable'] as $eMethod) {
						$values[$eMethod['id']] = \payment\MethodUi::getName($eMethod);
					}

					return $form->checkboxes('membershipMethods[]', $values, $e['membershipMethods'], ['columns' => 3, 'all' => FALSE]);

				};
				break;

			case 'membershipCheckOrder' :
				$d->group = fn(Configuration $e) => $e->asksMembershipCheck() ? [] : ['class' => 'hide'];
				break;

			case 'membershipIban' :
				$d->group = fn(Configuration $e) => $e->asksMembershipTransfer() ? [] : ['class' => 'hide'];
				break;

			case 'membershipTransferLabel' :
				$d->append = s("+ NOM Prénom");
				$d->group = fn(Configuration $e) => $e->asksMembershipTransfer() ? [] : ['class' => 'hide'];
				break;

			case 'membershipRenewAt' :
				$d->field = 'radio';
				$d->required = TRUE;
				$d->values = [
					Configuration::ANNIVERSARY => s("Un an après l'adhésion"),
					Configuration::FIXED_DATE => s("Chaque année à la même date"),
				];
				break;

			case 'membershipRenewDate' :
				$d->group = fn(Configuration $e) => ($e['membershipRenewAt'] === Configuration::FIXED_DATE) ? [] : ['class' => 'hide'];
				break;

			case 'emailMembership' :
				$d->field = 'yesNo';
				break;

			case 'emailMembershipDays' :
				$d->append = s("jours avant l'échéance");
				$d->group = fn(Configuration $e) => $e['emailMembership'] ? [] : ['class' => 'hide'];
				break;

			// Pas de `$d->field = 'radio'` : le champ d'un enum est déjà un groupe de radios, et le poser
			// à la main court-circuiterait la branche `enum` de `FormUi::createDynamicField()`, seule à
			// lire la nullabilité du schéma. Sans elle, `radios()` ajoute une option vide « Aucun »
			// (`empty($attributes['required'])`), et l'écran proposait trois modes d'inscription là où il
			// n'en existe que deux.
			case 'dutyMode' :
				$d->values = [
					Configuration::FREE => s("Les adhérents s'inscrivent eux-mêmes"),
					Configuration::OFFICE => s("Le bureau inscrit les adhérents"),
				];
				break;

			case 'dutySignupDays' :
				$d->append = s("jours avant la distribution");
				break;

			case 'dutiesRequired' :
				$d->append = s("par adhérent et par an");
				break;

			case 'dutyRemindDays' :
				$d->append = s("jours avant la distribution");
				break;

			case 'dutyAlertDays' :
				$d->append = s("jours avant la distribution");
				break;

			case 'remindDistributionDays' :
				$d->append = s("jours avant la distribution");
				break;

			case 'remindPaymentDays' :
				$d->append = s("jours avant la distribution");
				break;

		}

		return $d;

	}

}
?>
