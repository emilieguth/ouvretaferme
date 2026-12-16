<?php
namespace amap;

class MembershipUi {

	public function __construct() {
		\Asset::js('amap', 'membership.js');
	}

	public static function getProductName(): string {
		return s("Cotisation");
	}

	public static function urlCreateForCustomer(\selling\Customer $eCustomer): string {
		return '/amap/membership:create?customer='.$eCustomer['id'];
	}

	public static function urlUpdate(Membership $eMembership): string {
		return '/amap/membership:update?id='.$eMembership['id'];
	}

	/**
	 * La roue d'une adhésion de « Son adhésion », sur la forme de `CustomerUi::getUpdate()`, et sa
	 * zone de danger sur celle de la roue d'un contrat (`ContractUi`).
	 *
	 * Le droit et l'état ne se posent pas ensemble pour la roue, et c'est le dessin qui le demande :
	 * sans le droit, elle n'apparaît pas ; avec le droit et sans l'état, chaque geste fermé reste une
	 * entrée désactivée qui dit pourquoi, plutôt qu'un menu vide. Supprimer et modifier relèvent du
	 * même droit (`canDelete()` retombe sur `canWrite()`).
	 */
	private static function getActions(Membership $eMembership): string {

		if($eMembership->canUpdate() === FALSE) {
			return '';
		}

		$items = self::getUpdateItem($eMembership);

		$items .= '<div class="dropdown-divider"></div>';
		$items .= '<div class="dropdown-subtitle">'.\Asset::icon('exclamation-circle').'  '.s("Zone de danger").'  '.\Asset::icon('exclamation-circle').'</div>';

		$items .= self::getDeleteItem($eMembership);

		$title = encode($eMembership['customer']->getName()).'<div class="font-sm">'.self::getPeriod($eMembership).'</div>';

		return \main\DesignUi::getGear($items, $title);

	}

	/** « Modifier l'adhésion » de la roue, de la fiche comme de la liste des adhérents. */
	public static function getUpdateItem(Membership $eMembership): string {

		if($eMembership->acceptUpdate()) {
			return '<a href="'.self::urlUpdate($eMembership).'" class="dropdown-item">'.s("Modifier l'adhésion").'</a>';
		}

		$h = '<a class="dropdown-item disabled">';
			$h .= '<div class="util-item-label">'.s("Modifier l'adhésion").'</div>';
			$h .= '<div class="util-item-more">'.s("Vous ne pouvez plus modifier une adhésion expirée.").'</div>';
		$h .= '</a>';

		return $h;

	}

	/** « Supprimer l'adhésion » de la roue, de la fiche comme de la liste des adhérents. */
	public static function getDeleteItem(Membership $eMembership): string {

		if($eMembership->assertDelete()) {

			$confirm = $eMembership->hasSaleToCancel() ?
				s("Supprimer cette adhésion ? Cela annule aussi sa cotisation, et sans autre adhésion en cours, l'adhérent ne pourra plus souscrire de contrat.") :
				s("Supprimer cette adhésion ? Sans autre adhésion en cours, l'adhérent ne pourra plus souscrire de contrat.");

			return '<a data-ajax="/amap/membership:doDelete" post-id="'.$eMembership['id'].'" data-confirm="'.$confirm.'" class="dropdown-item">'.s("Supprimer l'adhésion").'</a>';

		}

		$h = '<a class="dropdown-item disabled">';
			$h .= '<div class="util-item-label">'.s("Supprimer l'adhésion").'</div>';
			$h .= '<div class="util-item-more">'.s("La cotisation est réglée ou facturée.").'</div>';
		$h .= '</a>';

		return $h;

	}

	public static function getPeriod(Membership $eMembership): string {
		return s("du {startAt} au {endAt}", ['startAt' => \util\DateUi::numeric($eMembership['startAt'], \util\DateUi::DATE), 'endAt' => \util\DateUi::numeric($eMembership['endAt'], \util\DateUi::DATE)]);
	}

	public static function getPaymentStatus(Membership $eMembership): string {

		return \payment\PaymentTransactionUi::getPaymentStatusBadge(new \selling\Sale([
			'paymentStatus' => $eMembership->getSalePaymentStatus(),
			'paidAt' => $eMembership['sale']['paidAt']
		]));

	}

	public static function getBadge(Membership $eMembership): string {

		if($eMembership['due']) {
			return '<span class="badge badge-dot '.self::getBadgeClass($eMembership).'"><span class="hide-xs-down">'.self::getStatus($eMembership).'</span><span class="hide-sm-up">'.s("À régler").'</span></span>';
		}

		return '<span class="badge badge-dot '.self::getBadgeClass($eMembership).'">'.self::getStatus($eMembership).'</span>';

	}

	private static function getBadgeClass(Membership $eMembership): string {

		if($eMembership['due']) {
			return 'badge-warning';
		}

		// `badge-info` suit `--secondary`, que le gabarit d'une structure redéfinit : il sortirait gris,
		// au ton d'une adhésion expirée.
		if($eMembership->isUpcoming()) {
			return 'badge-commercialisation';
		}

		return match($eMembership['status']) {
			Membership::VALID => 'badge-success',
			Membership::EXPIRED => 'badge-neutral'
		};

	}

	/**
	 * L'état d'une adhésion en un mot, le même à l'écran et dans les exports. Une cotisation à régler
	 * l'emporte sur tout le reste, parce que c'est ce que le bureau a encore à faire (`MembershipLib::whereDue()`) ;
	 * sinon une adhésion qui n'a pas commencé est à venir, quel que soit son statut.
	 */
	public static function getStatus(Membership $eMembership): string {

		if($eMembership['due']) {
			return s("Cotisation à régler");
		}

		if($eMembership->isUpcoming()) {
			return s("À venir");
		}

		return self::p('status')->values[$eMembership['status']];

	}

	/**
	 * Les adhésions sur la fiche d'un adhérent, la plus récente en tête. L'état n'y porte que son badge :
	 * ses dates sont celles de la période, sujet de la ligne, et ne se lisent pas deux fois. Le rappel de
	 * renouvellement envoyé à l'adhérent se lit sous la période de l'adhésion qu'il concerne.
	 *
	 * Chaque adhésion a sa roue (`getActions()`), un renouvellement enregistré d'avance et une adhésion
	 * d'un ancien adhérent compris : c'est le seul endroit où se modifie ou se supprime une adhésion autre
	 * que celle que retient la liste des adhérents. Le droit est celui de l'AMAP, le même pour toutes les
	 * adhésions de la fiche : la colonne ne se pose pas sans lui, pour un référent.
	 */
	public function getHistory(\Collection $cMembership): string {

		if($cMembership->empty()) {
			return '';
		}

		$gear = $cMembership->first()->canUpdate();

		$h = '<h3>'.s("Son adhésion").'</h3>';

		$h .= '<div class="mb-2">';
			$h .= '<table class="tr-even util-table-stack util-list-cards">';

				$h .= '<thead>';
					$h .= '<tr>';
						$h .= '<th>'.s("Période").'</th>';
						$h .= '<th class="text-end">'.s("Montant").'</th>';
						$h .= '<th>'.s("Règlement").'</th>';
						$h .= '<th>'.s("État").'</th>';
						if($gear) {
							$h .= '<th></th>';
						}
					$h .= '</tr>';
				$h .= '</thead>';

				$h .= '<tbody>';

					foreach($cMembership as $eMembership) {

						$h .= '<tr>';
							// Sous le badge, le rappel élargirait au téléphone la cellule que la carte pose en face de
							// la période, qui passerait sur quatre lignes à 360.
							$h .= '<td class="util-list-subject">';
								$h .= self::getPeriod($eMembership);
								if($eMembership['renewEmailedAt'] !== NULL) {
									$h .= '<div class="util-annotation">'.s("Rappel de renouvellement envoyé le {date}", ['date' => \util\DateUi::numeric($eMembership['renewEmailedAt'], \util\DateUi::DATE)]).'</div>';
								}
							$h .= '</td>';
							$h .= '<td class="text-end" data-label="'.s("Montant").'">'.self::getAmountCell($eMembership).'</td>';
							$h .= '<td class="td-min-content" data-label="'.s("Règlement").'">'.self::getPaymentCell($eMembership).'</td>';
							// Sur un téléphone, le badge se dit « À régler » : d'un seul tenant, « Cotisation à régler »
							// faisait défiler de 7 px l'historique de la fiche à 360, et la ligne est déjà celle d'une
							// adhésion, dans un tableau qui le dit.
							// Au téléphone, la roue prend le bout de la première rangée, en face de la période, comme sur les
							// autres fiches (`util-table-stack-action`), et le badge passe avec le règlement ; sans roue, le
							// badge tient sa place.
							$h .= '<td'.($gear ? ' data-label="'.s("État").'"' : ' class="util-table-stack-action"').'>';
								$h .= self::getBadge($eMembership);
							$h .= '</td>';
							if($gear) {
								$h .= '<td class="td-min-content text-end util-table-stack-action">'.self::getActions($eMembership).'</td>';
							}
						$h .= '</tr>';

					}

				$h .= '</tbody>';

			$h .= '</table>';
		$h .= '</div>';

		return $h;

	}

	/**
	 * Un rang sans montant et sans règlement laisserait deux cellules vides contiguës, qu'on lit comme
	 * un défaut de rendu plutôt que comme une absence de valeur : les deux portent alors le tiret de
	 * `\util\TextUi::none()`, demandé le 2026-09-23.
	 */
	private static function showsDash(Membership $eMembership): bool {
		return ($eMembership['amount'] === NULL and $eMembership['sale']->empty());
	}

	/**
	 * Le contenu de la cellule Montant : le montant, suivi du tarif et du moyen annoncé
	 * (`MembershipRequestUi::getChoice()`).
	 */
	private static function getAmountCell(Membership $eMembership): string {

		if(self::showsDash($eMembership)) {
			return \util\TextUi::none();
		}

		if($eMembership['amount'] === NULL) {
			return '';
		}

		return MembershipPriceUi::getAmount($eMembership['amount']).MembershipRequestUi::getChoice($eMembership['priceName'], self::getMethodAnnotated($eMembership));

	}

	/**
	 * Le moyen annoncé à l'adhésion, qui annote le montant tant que la boite de règlement ne dit pas
	 * le moyen enregistré : la condition est celle de `\payment\PaymentTransactionUi::getPaymentBox()`,
	 * qui écrit ce moyen dès qu'un règlement existe, sauf pour une vente qui ne sera pas payée.
	 */
	private static function getMethodAnnotated(Membership $eMembership): \payment\Method {

		if(
			$eMembership['sale']->notEmpty() and
			$eMembership['sale']['cPayment']->notEmpty() and
			$eMembership->getSalePaymentStatus() !== \selling\Sale::NEVER_PAID
		) {
			return new \payment\Method();
		}

		return $eMembership['method'];

	}

	/**
	 * Le contenu de la cellule Règlement de « Son adhésion ».
	 *
	 * Le badge ne se pose que s'il dit ce que rien d'autre ne dit : la boîte rend déjà « Ne sera pas
	 * payée », et une cotisation due l'est déjà par son badge d'état, ce qui fait aussi taire le
	 * « Non payé » de la boite sous le moyen choisi (`withNotPaid`). La boite ne se rend pas sur une
	 * vente sans règlement quand la cotisation n'accepte aucun moyen qui se pose à la main : son
	 * « Choisir » proposerait les moyens manuels de la structure (`\payment\PaymentPageLib`), que la cotisation
	 * n'accepte pas.
	 */
	private static function getPaymentCell(Membership $eMembership): string {

		if($eMembership['sale']->empty()) {
			return self::showsDash($eMembership) ? \util\TextUi::none() : '';
		}

		$neverPaid = ($eMembership->getSalePaymentStatus() === \selling\Sale::NEVER_PAID);
		$paymentEmpty = $eMembership['sale']['cPayment']->empty();

		$h = '';

		if(
			$paymentEmpty and
			$neverPaid === FALSE and
			$eMembership['due'] === FALSE
		) {
			$h .= self::getPaymentStatus($eMembership).' ';
		}

		if(
			$paymentEmpty === FALSE or
			$neverPaid or
			$eMembership['eConfiguration']->hasMethodManual()
		) {
			$h .= \payment\PaymentTransactionUi::getPaymentBox($eMembership['sale'], optimize: TRUE, withNotPaid: $eMembership['due'] === FALSE);
		}

		return $h;

	}

	/**
	 * La cotisation qui reste à régler, sur l'accueil de l'adhérent, avec de quoi la régler par chaque
	 * moyen que `MembershipLib::fillSettleMethods()` a retenu. Le deck est ouvert : rien derrière lui
	 * ne s'ouvre, ce qu'il faut pour payer est sur l'accueil. Sa bande d'état porte l'accent de ce
	 * qui reste à faire, comme les autres decks à faire de l'accueil : c'est un geste qu'il réclame.
	 */
	public function getDue(Membership $eMembership, Configuration $eConfiguration): string {

		$eMembership->expects(['customer', 'cMethodSettle']);

		$h = '<div class="util-deck util-deck-open util-deck-accent-todo mb-2">';

			$h .= \main\DesignUi::getDeckHead('wallet2', 'commercialisation', s("Ma cotisation"), self::getDuePhrase($eMembership));

			$h .= '<div class="util-deck-band util-deck-band-state">'.s("À régler").'</div>';

			if($eMembership['cMethodSettle']->notEmpty()) {

				$h .= '<div class="util-deck-fold">';
					$h .= '<div class="util-deck-content">';
						$h .= '<dl class="util-presentation util-presentation-1 util-presentation-max-content">';

							foreach($eMembership['cMethodSettle'] as $eMethod) {
								foreach(self::getSettlePairs($eMethod, $eConfiguration, $eMembership['customer']) as [$label, $value]) {
									$h .= '<dt>'.$label.'</dt><dd>'.$value.'</dd>';
								}
							}

						$h .= '</dl>';
					$h .= '</div>';
				$h .= '</div>';

			}

		$h .= '</div>';

		return $h;

	}

	/**
	 * Le tarif ne se nomme que sur une cotisation entière : après un règlement partiel, son montant
	 * contredirait le reste à régler.
	 */
	public static function getDuePhrase(Membership $eMembership): string {

		$eMembership->expects(['priceName', 'remaining', 'partial']);

		$amount = '<b>'.\util\TextUi::money($eMembership['remaining']).'</b>';

		if($eMembership['partial']) {
			return s("Votre cotisation n'est réglée qu'en partie, il reste {amount} à régler.", ['amount' => $amount]);
		}

		if($eMembership['priceName'] === NULL) {
			return s("Votre cotisation de {amount} n'est pas encore réglée.", ['amount' => $amount]);
		}

		return s("Votre cotisation de {amount} {price} n'est pas encore réglée.", ['amount' => $amount, 'price' => MembershipPriceUi::getAtPrice($eMembership['priceName'])]);

	}

	/**
	 * Ce qu'il faut pour régler la cotisation par un moyen, en paires d'un libellé et de sa valeur, que le deck
	 * du retiré (`getDue()`) et la tuile de l'onglet Adhésion (`getSpaceFee()`) rangent chacun à sa façon.
	 * L'ordre du chèque est facultatif dans les réglages, l'IBAN et le libellé sont exigés avec le virement.
	 */
	private static function getSettlePairs(\payment\Method $eMethod, Configuration $eConfiguration, \selling\Customer $eCustomer): array {

		if($eMethod['fqn'] === \payment\MethodLib::TRANSFER) {
			return self::getTransferPairs($eConfiguration['membershipIban'], $eConfiguration['membershipTransferLabel'], $eCustomer);
		}

		if(
			$eMethod['fqn'] === \payment\MethodLib::CHECK and
			$eConfiguration['membershipCheckOrder'] !== NULL
		) {
			return [[s("Chèque à l'ordre de"), encode($eConfiguration['membershipCheckOrder'])]];
		}

		return [[\payment\MethodUi::getName($eMethod), s("Auprès du bureau")]];

	}

	/**
	 * L'IBAN et le libellé d'un virement, en libellés et valeurs d'une liste `util-presentation` : ceux
	 * de la cotisation, et ceux du contrat sur la fiche de la souscription et à sa signature
	 * (`SubscriptionUi::getPaymentMethods()`, `getSubscribeRule()`).
	 */
	public static function getTransferRows(string $iban, string $label, \selling\Customer $eCustomer): string {

		$h = '';

		foreach(self::getTransferPairs($iban, $label, $eCustomer) as [$transferLabel, $value]) {
			$h .= '<dt>'.$transferLabel.'</dt><dd>'.$value.'</dd>';
		}

		return $h;

	}

	private static function getTransferPairs(string $iban, string $label, \selling\Customer $eCustomer): array {

		return [
			[s("IBAN"), encode(self::getIban($iban))],
			[s("Libellé du virement"), encode(self::getTransferLabel($label, $eCustomer))]
		];

	}

	/** Par groupes de quatre, comme sur un RIB. */
	public static function getIban(string $iban): string {
		return implode(' ', str_split($iban, 4));
	}

	/**
	 * Le libellé que l'AMAP ou le producteur a réglé, complété du nom de l'adhérent dans l'ordre que le
	 * réglage annonce (« NOM Prénom »), qui n'est pas celui du nom de la fiche.
	 */
	public static function getTransferLabel(string $label, \selling\Customer $eCustomer): string {

		$eCustomer->expects(['firstName', 'lastName']);

		$name = ($eCustomer['firstName'] !== NULL and $eCustomer['lastName'] !== NULL)
			? mb_strtoupper($eCustomer['lastName']).' '.$eCustomer['firstName']
			: $eCustomer->getName();

		return $label.' '.$name;

	}

	/** L'e-mail de relance avant l'échéance, sans lien de renouvellement tant que l'AMAP n'a pas de formulaire en ligne. */
	public static function getRenewMail(Membership $eMembership, \mail\Customize $eCustomize): array {

		$eMembership->expects(['eConfiguration']);

		[$subject, $template] = self::getCustomizeDefault(Membership::CUSTOMIZE_RENEW);

		if($eCustomize->notEmpty()) {

			$template = $eCustomize['template'];

			if($eCustomize['subject'] !== NULL) {
				$subject = $eCustomize['subject'];
			}

		}

		return \mail\CustomizeUi::getMail(
			$eMembership['eConfiguration']['amap'],
			$subject,
			$template,
			self::getCustomizeValues(Membership::CUSTOMIZE_RENEW, $eMembership),
			self::getCustomizeBlocks(Membership::CUSTOMIZE_RENEW, $eMembership)
		);

	}

	public static function getCustomizeTitle(string $type): string {

		return match($type) {
			Membership::CUSTOMIZE_RENEW => s("Personnaliser l'e-mail de relance des adhérents")
		};

	}

	public static function getCustomizeVariables(string $type): array {

		return match($type) {
			Membership::CUSTOMIZE_RENEW => [
				'customer' => s("Nom de l'adhérent"),
				'structure' => s("Nom de l'AMAP"),
				'endDate' => s("Date de fin de l'adhésion"),
				'amount' => s("Montant de la cotisation"),
				'membership' => s("La date de fin et la cotisation, en tableau, sur une ligne seule")
			]
		};

	}

	public static function getCustomizeValues(string $type, Membership $eMembership): array {

		$eConfiguration = $eMembership['eConfiguration'];

		$customer = $eMembership['customer']->empty() ? s("Camille Martin") : $eMembership['customer']->getName();

		return match($type) {
			Membership::CUSTOMIZE_RENEW => [
				'customer' => encode($customer),
				'structure' => encode($eConfiguration['amap']['name']),
				'endDate' => \util\DateUi::numeric($eMembership['endAt'], \util\DateUi::DATE),
				'amount' => self::hasMembershipAmount($eMembership) ? ConfigurationUi::getMembershipPricesByName($eConfiguration['cMembershipPrice']) : '',
				'membership' => encode(implode("\n", \main\MailStructureUi::getItemsLines(self::getRenewItems($eMembership))))
			]
		};

	}

	public static function getCustomizeBlocks(string $type, Membership $eMembership): array {

		return match($type) {
			Membership::CUSTOMIZE_RENEW => [
				'membership' => \main\MailStructureUi::getItems(self::getRenewItems($eMembership))
			]
		};

	}

	public static function getCustomizeDefault(string $type): array {

		return match($type) {
			Membership::CUSTOMIZE_RENEW => [
				s("Votre adhésion à @structure se termine le @endDate"),
				s("Bonjour,

Votre adhésion à @structure arrive à échéance.

@membership

Pour la renouveler, répondez à cet e-mail ou adressez-vous à l'AMAP lors d'une distribution.

À bientôt,
@structure")
			]
		};

	}

	protected static function getRenewItems(Membership $eMembership): array {

		$items = [
			[s("Fin de l'adhésion"), \util\DateUi::numeric($eMembership['endAt'], \util\DateUi::DATE)]
		];

		if(self::hasMembershipAmount($eMembership)) {
			$items[] = [s("Cotisation"), ConfigurationUi::getMembershipPricesByName($eMembership['eConfiguration']['cMembershipPrice'])];
		}

		return $items;

	}

	public function create(Membership $eMembership, \Collection $cMethod): \Panel {

		$eMembership->expects(['amap', 'customer', 'eConfiguration']);

		$form = new \util\FormUi();

		$h = $form->openAjax('/amap/membership:doCreate', ['id' => 'amap-membership-create']);

			$h .= $form->hidden('amap', $eMembership['amap']);

			$h .= $form->hidden('customer', $eMembership['customer']);

			$h .= $this->getPriceGroup($form, $eMembership);
			$h .= $this->getAmountGroup($form, $eMembership, TRUE);

			$h .= $form->dynamicGroup($eMembership, 'startAt');

			$h .= $this->getPaidGroups($form, $eMembership, $cMethod);

			$h .= $form->group(
				content: $form->submit(s("Enregistrer"))
			);

		$h .= $form->close();

		return new \Panel(
			id: 'panel-amap-membership-create',
			title: s("Enregistrer une adhésion"),
			subTitle: encode($eMembership['customer']->getName()),
			body: $h
		);

	}

	/**
	 * Le panneau d'« Enregistrer l'adhésion », la barre de la vue « sans adhésion » : les champs du
	 * panneau d'une seule adhésion, sans le montant, qui est celui du tarif choisi pour tout le lot. Un
	 * seul tarif se poste sans se choisir (`getPriceGroup()`) : son nom et son montant passent en
	 * sous-titre, pour que le bureau sache ce qu'il enregistre.
	 */
	public function createCollection(Membership $eMembership, \Collection $cCustomer, \Collection $cMethod): \Panel {

		$eMembership->expects(['eConfiguration' => ['cMembershipPrice']]);

		$form = new \util\FormUi();

		$h = $form->openAjax('/amap/customer:doCreateMembershipCollection', ['id' => 'amap-membership-create-collection']);

			foreach($cCustomer as $eCustomer) {
				$h .= $form->hidden('ids[]', $eCustomer);
			}

			$h .= $this->getPriceGroup($form, $eMembership);

			$h .= $form->dynamicGroup($eMembership, 'startAt');

			$h .= $this->getPaidGroups($form, $eMembership, $cMethod);

			$h .= $form->group(
				content: $form->submit(s("Enregistrer"))
			);

		$h .= $form->close();

		$cMembershipPrice = $eMembership['eConfiguration']['cMembershipPrice'];

		if($cMembershipPrice->count() === 1) {
			$eMembershipPrice = $cMembershipPrice->first();
			$subTitle = s("{name}, {amount}", ['name' => encode($eMembershipPrice['name']), 'amount' => MembershipPriceUi::getAmount($eMembershipPrice['amount'])]);
		} else {
			$subTitle = '';
		}

		return new \Panel(
			id: 'panel-amap-membership-create-collection',
			title: p("Enregistrer une adhésion", "Enregistrer {value} adhésions", $cCustomer->count()),
			subTitle: $subTitle,
			body: $h
		);

	}

	/**
	 * Le moyen de règlement, puis « Réglée » ou « À encaisser » : sur « Réglée », la cotisation est
	 * marquée payée avec ce moyen dès l'enregistrement (`MembershipLib::payCreated()`). Une AMAP qui
	 * n'accepte aucun moyen pour la cotisation a les mêmes champs, sur les moyens que la cotisation
	 * peut accepter (`ConfigurationLib::getMembershipMethodsOffice()`) : le moyen choisi devient celui
	 * du règlement attendu de la vente, que « Marquer payées » solde ensuite (`Membership::getPayMethod()`).
	 */
	private function getPaidGroups(\util\FormUi $form, Membership $eMembership, \Collection $cMethod): string {

		if(
			self::hasMembershipAmount($eMembership) === FALSE or
			$cMethod->empty()
		) {
			return '';
		}

		$h = $form->group(
			s("Moyen de règlement"),
			$form->select('method', \payment\MethodUi::getValuesByCustomer($cMethod, $eMembership['customer']), NULL, ['placeholder' => s("Pas encore choisi")]),
			['data-wrapper' => 'method']
		);

		$h .= $form->group(
			s("Cotisation"),
			$form->yesNo('paid', FALSE, ['yes' => s("Réglée"), 'no' => s("À encaisser")]),
			['data-wrapper' => 'paid']
		);

		return $h;

	}

	/**
	 * Le panneau de l'enregistrement, sans l'adhérent : en changer ferait une autre adhésion, et
	 * l'état se calcule (`MembershipLib::expire()`). Le règlement reste sur la ligne de
	 * l'historique de la fiche de l'adhérent, pour qu'une vente n'ait qu'un seul chemin de paiement à l'écran.
	 */
	public function update(Membership $eMembership, array $properties): \Panel {

		$eMembership->expects(['customer', 'eConfiguration', 'sale']);

		$form = new \util\FormUi();

		$h = $form->openAjax('/amap/membership:doUpdate', ['id' => 'amap-membership-update']);

			$h .= $form->hidden('id', $eMembership);

			if($eMembership['origin'] !== NULL) {
				$h .= $form->hidden('origin', $eMembership['origin']);
			}

			$editable = in_array('amount', $properties);

			if(self::hasMembershipAmount($eMembership)) {

				$note = $editable ? '' : \main\DesignUi::getCallout('info', self::getAmountFrozen($eMembership));

				$h .= $this->getAmountGroup($form, $eMembership, $editable, $note);

			}

			$h .= $form->dynamicGroup($eMembership, 'startAt');

			$h .= $form->group(
				content: $form->submit(s("Enregistrer"))
			);

		$h .= $form->close();

		return new \Panel(
			id: 'panel-amap-membership-update',
			title: s("Modifier l'adhésion"),
			subTitle: encode($eMembership['customer']->getName()),
			body: $h
		);

	}

	/** Un tarif unique se poste sans se choisir, comme sur le formulaire public. */
	private function getPriceGroup(\util\FormUi $form, Membership $eMembership): string {

		$cMembershipPrice = $eMembership['eConfiguration']['cMembershipPrice'];

		return match($cMembershipPrice->count()) {
			0 => '',
			1 => $form->hidden('price', $cMembershipPrice->first()),
			default => $form->dynamicGroup($eMembership, 'priceName')
		};

	}

	/**
	 * Le montant est un champ quand `$editable`, du texte sinon : une valeur figée ne se rend jamais
	 * en champ désactivé. `update()` tient cet argument de la liste des propriétés que la route
	 * calcule une fois pour l'écran et pour l'écriture, si bien que le panneau ne peut pas offrir ce
	 * qu'elle refuse ; `create()` le passe à vrai, une adhésion neuve n'ayant aucun motif de figer.
	 */
	private function getAmountGroup(\util\FormUi $form, Membership $eMembership, bool $editable, string $note = ''): string {

		if(self::hasMembershipAmount($eMembership) === FALSE) {
			return '';
		}

		if($editable) {
			return $form->group(
				self::p('amount')->label,
				$form->dynamicField($eMembership, 'amount').$note,
				['data-wrapper' => 'amount']
			);
		}

		// Sans `dynamicField()` devant lui, `FormUi::group()` rattacherait le libellé au dernier champ
		// émis, qui est le `hidden` de l'identifiant.
		return $form->group(
			self::p('amount')->label,
			($eMembership['amount'] === NULL ? '<span class="util-empty">'.s("Non renseigné").'</span>' : \util\TextUi::money($eMembership['amount'])).$note,
			['data-wrapper' => 'amount', 'for' => FALSE]
		);

	}

	/**
	 * L'AMAP facture une cotisation. C'est la configuration qui le dit, jamais l'adhésion : une adhésion
	 * enregistrée avant que la cotisation existe n'a ni montant ni vente, et son montant se montre quand
	 * même, marqué non renseigné, plutôt que de faire disparaître la notion de cotisation de l'écran.
	 */
	private static function hasMembershipAmount(Membership $eMembership): bool {
		return $eMembership['eConfiguration']->hasMembershipPrice();
	}

	/**
	 * Pourquoi le montant ne se modifie plus. La première branche ne répond à aucune condition de
	 * `getPropertiesUpdate()` : elle est posée devant les autres pour qu'une adhésion enregistrée
	 * avant la cotisation n'hérite pas de la note de l'adhésion sans vente, vraie elle aussi mais qui
	 * explique autre chose. Les trois suivantes reprennent les motifs que la route écarte, chacune en
	 * interrogeant celui qu'elle annonce, et `paidAt` ne choisit que la formulation du règlement. Le
	 * repli final ne prétend aucun motif : il couvre ce qu'un motif futur de la route écarterait.
	 */
	private static function getAmountFrozen(Membership $eMembership): string {

		if($eMembership['amount'] === NULL) {
			return s("L'AMAP a fixé le montant de la cotisation après cette adhésion.");
		}

		if($eMembership['sale']->empty()) {
			return s("Cette adhésion ne porte aucune cotisation à régler, son montant ne change plus.");
		}

		if($eMembership['sale']['invoice']->notEmpty()) {
			return s("Cette cotisation est facturée, et un document émis fige le montant qu'il porte.");
		}

		if($eMembership['sale']->acceptDeletePaymentStatus() === FALSE) {

			if($eMembership['sale']['paidAt'] === NULL) {
				return s("L'AMAP a reçu un règlement sur cette cotisation, son montant ne change plus.");
			}

			return s("L'adhérent a réglé cette cotisation le {date}, son montant ne change plus.", ['date' => \util\DateUi::numeric($eMembership['sale']['paidAt'], \util\DateUi::DATE)]);

		}

		return s("Vous ne pouvez plus modifier le montant de cette cotisation.");

	}

	/**
	 * La carte de l'adhésion sur la page d'une invitation à re-souscrire, sur la commande par date et
	 * dans le formulaire de plusieurs contrats : la période qui s'ouvre, puis le tarif et le moyen de
	 * la dernière adhésion cochés (`MembershipLib::getNewRenewal()`). Les champs sont ceux du
	 * formulaire public (`MembershipRequestUi`), sous les mêmes noms.
	 *
	 * Le renouvellement est dit aux mots de la marche « Mon adhésion » de la planche (planche 15,
	 * reprise du 23/11, point 1) : c'est la signature qui renouvelle, et qui engage sur la cotisation.
	 */
	public static function getRenewalChoice(\util\FormUi $form, Membership $eMembership): string {

		$cMembershipPrice = $eMembership['eConfiguration']['cMembershipPrice'];

		$h = '<p>'.($eMembership['renewed']
			? s("Votre signature renouvelle votre adhésion avec cette souscription, {value}.", self::getPeriod($eMembership))
			: s("Vous adhérez avec cette souscription, {value}.", self::getPeriod($eMembership))).'</p>';

		if($cMembershipPrice->count() === 1) {
			$amount = MembershipPriceUi::getAmount($cMembershipPrice->first()['amount']);
			$h .= $form->hidden('price', $cMembershipPrice->first()['id']);
			$h .= '<p>'.($eMembership['renewed']
				? s("Elle vous engage sur la cotisation de <b>{value}</b>.", $amount)
				: s("La cotisation est de <b>{value}</b>.", $amount)).'</p>';
		}

		$h .= self::getRenewalFields($form, $eMembership);

		return $h;

	}

	/**
	 * Ce qui se choisit de l'adhésion qu'on renouvelle en souscrivant : le tarif en cartes quand le
	 * collectif en a plusieurs, puis le moyen de règlement quand il le demande, ceux de la dernière
	 * adhésion cochés. Un tarif seul ne se choisit pas, et l'appelant le poste en champ caché.
	 */
	public static function getRenewalFields(\util\FormUi $form, Membership $eMembership): string {

		$eConfiguration = $eMembership['eConfiguration'];
		$cMembershipPrice = $eConfiguration['cMembershipPrice'];

		$h = '';

		if($cMembershipPrice->count() > 1) {
			$h .= '<div class="mb-1" data-wrapper="priceName">'.self::getPriceChoices($form, $cMembershipPrice, $eMembership['eMembershipPriceChecked']).'</div>';
		}

		if($eConfiguration->asksMembershipMethod()) {

			$values = [];

			foreach($eConfiguration['cMethodAccepted'] as $eMethod) {
				$values[$eMethod['id']] = \payment\MethodUi::getName($eMethod);
			}

			$h .= '<div data-wrapper="method">'.$form->radios('method', $values, $eMembership['eMethodChecked']['id'], ['required' => TRUE, 'columns' => 3]).'</div>';

		}

		return $h;

	}

	/**
	 * Les tarifs de la cotisation en cartes (`util-choices-cards`) : le nom de chacun et son montant,
	 * le choix se départageant par ses chiffres. Le champ se poste sous le nom `price`, celui du
	 * formulaire public, et chaque case porte son montant (`data-amount`), que `membership.js` reporte
	 * dans le champ Montant de qui enregistre l'adhésion. `$eMembershipPriceChecked` est coché, aucun quand il est vide.
	 */
	public static function getPriceChoices(\util\FormUi $form, \Collection $cMembershipPrice, MembershipPrice $eMembershipPriceChecked): string {

		$h = '<div class="util-choices util-choices-cards" data-field="price">';

			foreach($cMembershipPrice as $eMembershipPrice) {

				$h .= '<label class="util-choice">';
					$h .= $form->inputRadio('price', $eMembershipPrice['id'], NULL, $eMembershipPriceChecked->empty() ? NULL : $eMembershipPriceChecked['id'], ['required' => TRUE, 'data-amount' => $eMembershipPrice['amount']]);
					$h .= '<b>'.encode($eMembershipPrice['name']).'</b>';
					$h .= '<span><span class="util-unit">'.MembershipPriceUi::getAmount($eMembershipPrice['amount']).'</span></span>';
				$h .= '</label>';

			}

		$h .= '</div>';

		return $h;

	}

	public static function getPeriodField(\util\FormUi $form, Membership $eMembership): string {

		return $form->inputGroup(
			$form->addon(s("Du")).
			$form->date('startAt', $eMembership['startAt']).
			$form->addon(s("au")).
			$form->date('endAt', $eMembership['endAt'])
		);

	}

	/**
	 * L'onglet Adhésion de Mon espace, en tuiles : la cotisation quand l'AMAP en demande une, la charte quand elle en
	 * a une. Seule, la charte se lit entière. À côté d'une cotisation, une charte acceptée se replie sous son
	 * acceptation, et celle que l'adhérent n'a pas encore acceptée reste ouverte, sans ligne d'acceptation.
	 */
	public function getSpace(\structure\Structure $eStructure, Configuration $eConfiguration, Membership $eMembershipDue, Membership $eMembershipRetained, ?string $charterAcceptedAt): string {

		$tiles = [];

		if($eConfiguration->hasFeature('membership')) {
			$tiles[] = $this->getSpaceFee($eStructure, $eConfiguration, $eMembershipDue, $eMembershipRetained);
		}

		if($eConfiguration->hasCharter()) {
			$tiles[] = $this->getSpaceCharter($eStructure, $eConfiguration, $charterAcceptedAt, $tiles !== []);
		}

		if($tiles === []) {
			return '';
		}

		return \main\DesignUi::getTiles(implode('', $tiles), [(string)count($tiles)], 'mb-2');

	}

	/**
	 * La tuile de la cotisation : son état en grand (`getSpaceFigure()`), puis, pour une cotisation à régler, de quoi
	 * la régler par chaque moyen que `MembershipLib::fillSettleMethods()` a retenu, son tarif et sa période ; pour
	 * une adhésion réglée, son montant. Sans adhésion valide, le pied mène au geste d'adhésion (`getAsk()`).
	 */
	private function getSpaceFee(\structure\Structure $eStructure, Configuration $eConfiguration, Membership $eMembershipDue, Membership $eMembershipRetained): string {

		[$value, $label, $tone] = self::getSpaceFigure($eMembershipDue, $eMembershipRetained);

		$rows = [];

		if($eMembershipDue->notEmpty()) {

			// Une valeur longue, un IBAN ou un libellé de virement, passe sous son libellé, dans un rang d'une seule cellule.
			foreach($eMembershipDue['cMethodSettle'] as $eMethod) {
				foreach(self::getSettlePairs($eMethod, $eConfiguration, $eMembershipDue['customer']) as [$settleLabel, $settleValue]) {
					$rows[] = [$settleLabel.'<div><b>'.$settleValue.'</b></div>', ''];
				}
			}

			// Après un règlement partiel, le montant du tarif contredirait le reste à régler.
			if($eMembershipDue['priceName'] !== NULL and $eMembershipDue['partial'] === FALSE) {
				$rows[] = [self::p('priceName')->label, encode($eMembershipDue['priceName'])];
			}

			$rows[] = [self::p('startAt')->label, self::getPeriod($eMembershipDue)];

		} else if(
			$tone === 'success' and
			$eMembershipRetained['amount'] !== NULL
		) {
			$rows[] = [self::p('amount')->label, '<b>'.\util\TextUi::money($eMembershipRetained['amount']).'</b>'];
		}

		[$url, $more] = ($tone === 'todo') ? self::getAsk($eStructure, $eConfiguration) : ['', ''];

		return HomeUi::getTile('wallet2', s("Ma cotisation"), HomeUi::getTileFigure($value, $label, $tone).HomeUi::getTileRows($rows), $url, $more);

	}

	/**
	 * L'état de la cotisation en valeur, libellé et teinte de `HomeUi::getTileFigure()`. Une cotisation à régler est
	 * orangée, comme son badge chez le bureau (`getBadgeClass()`) ; une adhésion expirée ou absente attend un geste ;
	 * une adhésion valide ou à venir ne demande rien, et se dit réglée quand sa vente l'est.
	 */
	public static function getSpaceFigure(Membership $eMembershipDue, Membership $eMembershipRetained): array {

		if($eMembershipDue->notEmpty()) {

			$label = $eMembershipDue['partial']
				? s("à régler sur {value}", \util\TextUi::money($eMembershipDue['sale']['priceIncludingVat']))
				: s("à régler");

			return [\util\TextUi::money($eMembershipDue['remaining']), $label, 'warning'];

		}

		if($eMembershipRetained->empty()) {
			return [s("Sans adhésion"), '', 'todo'];
		}

		if($eMembershipRetained['status'] === Membership::EXPIRED) {
			return [self::getStatus($eMembershipRetained), self::getPeriod($eMembershipRetained), 'todo'];
		}

		$paid = (
			$eMembershipRetained['sale']->notEmpty() and
			in_array($eMembershipRetained->getSalePaymentStatus(), [\selling\Sale::PAID, \selling\Sale::OVERPAID], TRUE)
		);

		$label = $eMembershipRetained->isUpcoming()
			? self::getPeriod($eMembershipRetained)
			: s("jusqu'au {value}", \util\DateUi::numeric($eMembershipRetained['endAt'], \util\DateUi::DATE));

		return [$paid ? s("Réglée") : self::getStatus($eMembershipRetained), $label, 'success'];

	}

	/**
	 * La charte : son texte et le PDF joint, chacun quand il existe. Une charte acceptée le dit en grand quand elle est
	 * seule, et en une ligne au-dessus du texte replié à côté de la cotisation (`$folded`).
	 */
	private function getSpaceCharter(\structure\Structure $eStructure, Configuration $eConfiguration, ?string $charterAcceptedAt, bool $folded): string {

		$text = ($eConfiguration['charter'] !== NULL) ? new \editor\EditorUi()->value($eConfiguration['charter'], [], ['class' => 'mt-1']) : '';

		$h = '';

		if($charterAcceptedAt === NULL) {
			$h .= $text;
		} else {

			$date = \util\DateUi::numeric($charterAcceptedAt, \util\DateUi::DATE);

			if($folded) {

				$h .= '<p class="color-success"><b>'.\Asset::icon('check-lg').' '.s("Acceptée le {value}", $date).'</b></p>';

				if($text !== '') {
					$h .= \main\DesignUi::getFold(\main\DesignUi::getFoldHead(s("Lire la charte")), $text);
				}

			} else {
				$h .= HomeUi::getTileFigure(s("Acceptée"), s("le {value}", $date), 'success').$text;
			}

		}

		[$url, $more, $moreAttributes] = ($eConfiguration['charterFile'] !== NULL)
			? [ConfigurationUi::urlCharterFile($eStructure), \Asset::icon('file-pdf').' '.s("Télécharger le PDF joint"), ['data-ajax-download' => '', 'data-waiter' => '']]
			: ['', '', []];

		return HomeUi::getTile('person-vcard', s("La charte"), $h, $url, $more, $moreAttributes);

	}

	/**
	 * Le geste d'adhésion, en adresse et libellé : le formulaire quand l'AMAP l'a ouvert (`membershipRequestOpen`,
	 * posé par la page), sinon un e-mail au bureau.
	 */
	public static function getAsk(\structure\Structure $eStructure, Configuration $eConfiguration): array {

		if($eConfiguration['membershipRequestOpen']) {
			return [MembershipRequestUi::urlPublic($eStructure), s("Demander mon adhésion")];
		}

		return ['mailto:'.encode($eStructure['legalEmail']).'?subject='.encode(rawurlencode(s("Adhésion à {value}", $eStructure['name']))), s("Écrire au bureau")];

	}

	public static function p(string $property): \PropertyDescriber {

		$d = Membership::model()->describer($property, [
			'customer' => s("Adhérent"),
			'priceName' => s("Tarif"),
			'amount' => s("Montant"),
			'startAt' => s("Période"),
			'status' => s("État"),
		]);

		switch($property) {

			// Les tarifs en cartes (`getPriceChoices()`), chacun portant son montant.
			// Le champ se poste sous le nom `price`, mais l'étape `offered` refuse `priceName` : le groupe
			// porte le nom de la propriété pour que le refus se pose sous le champ.
			case 'priceName' :
				$d->wrapper = 'priceName';
				$d->field = fn(\util\FormUi $form, Membership $e) => MembershipUi::getPriceChoices($form, $e['eConfiguration']['cMembershipPrice'], $e['eMembershipPriceChecked']);
				break;

			case 'amount' :
				$d->unit = s("€");
				break;

			// Un groupe nommé pour les deux dates : `data-wrapper` se lit en liste, un refus sur l'une ou
			// l'autre s'y pose. `dynamicField()` appelle la fermeture par `Closure::call()`, qui rebase la
			// portée : la classe est nommée, jamais `self::`.
			case 'startAt' :
				$d->wrapper = 'startAt endAt';
				$d->field = fn(\util\FormUi $form, Membership $e) => MembershipUi::getPeriodField($form, $e);
				break;

			case 'status' :
				$d->values = [
					Membership::VALID => s("Valide"),
					Membership::EXPIRED => s("Expirée"),
				];
				break;

		}

		return $d;

	}

}
?>
