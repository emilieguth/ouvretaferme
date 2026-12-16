<?php
namespace shop;

/**
 * L'e-mail d'ouverture des ventes programmé : l'e-mail des clients, son bloc dans l'onglet E-mails,
 * l'état de l'annonce sur les livraisons à venir, et les deux e-mails à la structure (compte rendu,
 * avis de non-envoi). Le calcul est dans `OpenLib`.
 *
 * Planche validée le 22/09/2026, en seconde version, lot 12 du chantier commercialisation.
 */
class OpenUi {

	/**
	 * L'e-mail d'un envoi, pour les dates de sa campagne. `$footer` porte le lien de désinscription du
	 * destinataire ; l'aperçu s'en passe.
	 */
	public static function getMail(Shop $eShop, \mail\Customize $eCustomize, \Collection $cDate, string $sendAt, ?string $footer = NULL): array {

		[$subject, $template] = self::getCustomizeDefault(Shop::CUSTOMIZE_OPEN);

		if($eCustomize->notEmpty()) {

			$template = $eCustomize['template'];

			if($eCustomize['subject'] !== NULL) {
				$subject = $eCustomize['subject'];
			}

		}

		return \mail\CustomizeUi::getMail(
			$eShop['structure'],
			$subject,
			$template,
			self::getValues($eShop, $cDate, $sendAt),
			self::getBlocks($eShop, $cDate, $sendAt),
			$footer
		);

	}

	/**
	 * Le contenu que garde la campagne, pour l'écran Campagnes : la version texte de l'e-mail, un
	 * paragraphe par bloc de lignes.
	 */
	public static function getCampaignContent(string $text): string {

		$h = '';

		foreach(preg_split("/\n{2,}/", trim($text)) as $paragraph) {
			$h .= '<p>'.\util\TextUi::multiline($paragraph).'</p>';
		}

		return $h;

	}

	public static function getCustomizeTitle(string $type): string {

		return match($type) {
			Shop::CUSTOMIZE_OPEN => s("Personnaliser l'e-mail d'ouverture des ventes")
		};

	}

	public static function getCustomizeVariables(string $type): array {

		return match($type) {
			Shop::CUSTOMIZE_OPEN => [
				'shop' => s("Nom de la boutique"),
				'structure' => s("Nom de votre structure"),
				'link' => s("Lien vers la boutique"),
				'dates' => s("Les livraisons annoncées, avec leurs dates de commande, leurs modes de livraison et le lien pour commander"),
				'products' => s("Les produits proposés à chaque livraison annoncée")
			]
		};

	}

	public static function getCustomizeValues(string $type, Shop $eShop): array {

		return match($type) {
			Shop::CUSTOMIZE_OPEN => self::getValues($eShop, $eShop['cDateOpen'], $eShop['openAt'])
		};

	}

	public static function getCustomizeBlocks(string $type, Shop $eShop): array {

		return match($type) {
			Shop::CUSTOMIZE_OPEN => self::getBlocks($eShop, $eShop['cDateOpen'], $eShop['openAt'])
		};

	}

	public static function getCustomizeDefault(string $type): array {

		return match($type) {
			Shop::CUSTOMIZE_OPEN => [
				s("Les commandes sont ouvertes sur @shop"),
				s("Bonjour,

Les commandes sont ouvertes sur notre boutique @shop.

@dates

@link

À bientôt,
@structure")
			]
		};

	}

	protected static function getValues(Shop $eShop, \Collection $cDate, string $sendAt): array {

		$dates = [];
		$products = [];

		foreach($cDate as $eDate) {

			$dates[] = implode("\n", array_merge(
				[self::getDateTitle($eDate)],
				self::getDateLines($eDate, $sendAt),
				[ShopUi::dateUrl($eShop, $eDate)]
			));

			$products[] = self::getDateTitle($eDate)."\n".self::getDateProducts($eDate);

		}

		return [
			'shop' => encode($eShop['name']),
			'structure' => encode($eShop['structure']['name']),
			'link' => ShopUi::url($eShop),
			'dates' => encode(implode("\n\n", $dates)),
			'products' => encode(implode("\n\n", $products))
		];

	}

	/**
	 * Un cadre par livraison, sur le modèle du point de retrait de la confirmation de commande.
	 */
	protected static function getBlocks(Shop $eShop, \Collection $cDate, string $sendAt): array {

		$dates = '';
		$products = '';

		foreach($cDate as $eDate) {

			$content = encode(self::getDateOrder($eDate, $sendAt));

			$cPointHome = $eDate['cPoint']->find(fn(Point $ePoint) => $ePoint['type'] === Point::HOME, clone: FALSE);
			$cPointPlace = $eDate['cPoint']->find(fn(Point $ePoint) => $ePoint['type'] === Point::PLACE, clone: FALSE);

			if($cPointHome->notEmpty()) {
				$content .= '<div style="padding-top: 14px;">'.\main\MailStructureUi::getItemsTable([[s("À domicile"), '']], s("Livraison")).'</div>';
			}

			if($cPointPlace->notEmpty()) {
				$content .= '<div style="padding-top: 14px;">'.\main\MailStructureUi::getItemsTable(self::getPlaceItems($cPointPlace), p("Point de retrait", "Points de retrait", $cPointPlace->count())).'</div>';
			}

			$content .= '<div style="padding-top: 16px;">'.\main\MailStructureUi::linkTag(ShopUi::dateUrl($eShop, $eDate)).s("Commander pour cette livraison").'</a></div>';

			$dates .= \main\MailStructureUi::getPanel(self::getDateTitle($eDate), $content);

			$products .= \main\MailStructureUi::getPanel(self::getDateTitle($eDate), encode(self::getDateProducts($eDate)));

		}

		return [
			'dates' => $dates,
			'link' => \main\MailStructureUi::getAction(s("Voir la boutique"), ShopUi::url($eShop)),
			'products' => $products
		];

	}

	/**
	 * Un envoi n'annonce jamais une livraison sans produit : le cas n'existe que dans l'exemple d'une boutique
	 * qui n'a encore rien livré.
	 */
	protected static function getDateProducts(Date $eDate): string {

		if($eDate['products'] === []) {
			return s("Pas encore de produit pour cette livraison");
		} else {
			return implode(', ', $eDate['products']);
		}

	}

	protected static function getDateTitle(Date $eDate): string {
		return s("Livraison du {value}", self::getDayMonth($eDate['deliveryDate']));
	}

	/**
	 * La période de commande, avec son ouverture quand elle est encore à venir à l'instant de l'envoi.
	 */
	protected static function getDateOrder(Date $eDate, string $sendAt): string {

		if($eDate['orderStartAt'] !== NULL and $eDate['orderStartAt'] > $sendAt) {
			return s("Vous pouvez passer commande du {start} au {end}.", ['start' => self::getDayMonthHour($eDate['orderStartAt']), 'end' => self::getDayMonthHour($eDate['orderEndAt'])]);
		} else {
			return s("Vous pouvez passer commande jusqu'au {value}.", self::getDayMonthHour($eDate['orderEndAt']));
		}

	}

	/**
	 * La version texte : la période de commande, puis une ligne par mode de livraison.
	 */
	protected static function getDateLines(Date $eDate, string $sendAt): array {

		$lines = [self::getDateOrder($eDate, $sendAt)];

		foreach($eDate['cPoint'] as $ePoint) {

			$lines[] = match($ePoint['type']) {
				Point::PLACE => ($ePoint['slotStart'] === NULL) ?
					s("Retrait à {value}", $ePoint['name']) :
					s("Retrait à {value}, de {start} à {end}", ['value' => $ePoint['name'], 'start' => substr($ePoint['slotStart'], 0, 5), 'end' => substr($ePoint['slotEnd'], 0, 5)]),
				Point::HOME => s("Livraison à domicile")
			};

		}

		return array_values(array_unique($lines));

	}

	/**
	 * Une ligne par point de retrait, le créneau à droite.
	 */
	protected static function getPlaceItems(\Collection $cPoint): array {

		$items = [];

		foreach($cPoint as $ePoint) {
			$items[] = [
				encode($ePoint['name']),
				($ePoint['slotStart'] === NULL) ? '' : s("de {start} à {end}", ['start' => substr($ePoint['slotStart'], 0, 5), 'end' => substr($ePoint['slotEnd'], 0, 5)])
			];
		}

		return $items;

	}

	protected static function getDayMonth(string $date): string {
		return lcfirst(\util\DateUi::getDayName((int)date('N', strtotime($date)))).' '.\util\DateUi::textual(substr($date, 0, 10), \util\DateUi::DAY_MONTH);
	}

	protected static function getDayMonthHour(string $datetime): string {
		return s("{day} à {hour}", ['day' => self::getDayMonth($datetime), 'hour' => \util\DateUi::numeric($datetime, \util\DateUi::TIME_HOUR_MINUTE)]);
	}

	/**
	 * Les réglages, ajoutés au formulaire « Configuration des e-mails ».
	 */
	public static function getSettings(\util\FormUi $form, Shop $eShop): string {

		\Asset::js('shop', 'manage.js');

		// Le jour d'envoi ne se montre que si l'annonce part, sur le modèle du commentaire et de sa
		// consigne : un jour réglé sous « non » laisse croire qu'un e-mail partira quand même.
		return $form->dynamicGroups($eShop, ['emailOpen', 'emailOpenWeekday'], [
			'emailOpen' => function(\PropertyDescriber $d) {
				$d->attributes['callbackRadioAttributes'] = fn() => ['onclick' => 'ShopManage.changeEmailOpen(this)'];
			},
			'emailOpenWeekday' => $eShop['emailOpen'] ? NULL : function(\PropertyDescriber $d) {
				$d->group['class'] = 'hide';
			}
		]);

	}

	public static function getWeekdayField(\util\FormUi $form, Shop $eShop): string {

		$days = [];

		foreach(range(1, 7) as $day) {
			$days[$day] = \util\DateUi::getDayName($day);
		}

		// La colonne rend « 08:00:00 », que Firefox affiche avec ses secondes.
		return $form->inputGroup(
			$form->select('emailOpenWeekday', $days, $eShop['emailOpenWeekday'], ['mandatory' => TRUE]).
			$form->addon(s("à")).
			$form->time('emailOpenTime', ($eShop['emailOpenTime'] === NULL) ? NULL : substr($eShop['emailOpenTime'], 0, 5))
		);

	}

	/**
	 * Le bloc « Ouverture des ventes », en tête de « Personnalisation des e-mails », sur le modèle de la
	 * relance des adhérents de l'AMAP. Estompé quand l'annonce est éteinte, comme les confirmations qui
	 * ne s'appliquent pas à la boutique.
	 */
	public static function getBlock(Shop $eShop, \mail\Customize $eCustomize): string {

		[$title, , $html] = self::getMail($eShop, $eCustomize, $eShop['cDateOpen'], $eShop['openAt']);

		$h = '<div class="mb-2" style="'.($eShop['emailOpen'] ? '' : 'opacity: 0.33').'">';

			$h .= \main\DesignUi::getTitle(
				'h3',
				s("Ouverture des ventes"),
				'<div>'.
					'<a href="/mail/customize:create?structure='.$eShop['structure']['id'].'&type='.Shop::CUSTOMIZE_OPEN.'&shop='.$eShop['id'].'" class="btn btn-outline-primary">'.s("Personnaliser l'e-mail").'</a>'.
					($eCustomize->notEmpty() ? ' <a data-ajax="/mail/customize:doDelete" post-id="'.$eCustomize['id'].'" data-confirm="'.s("Revenir sur le titre et le contenu par défaut ?").'" class="btn btn-outline-primary">'.s("Réinitialiser").'</a>' : '').
				'</div>'
			);

			$h .= \main\DesignUi::getCallout('info', self::getBlockInfo($eShop));

			$h .= new \mail\CustomizeUi()->getMailExample($title, $html);

		$h .= '</div>';

		return $h;

	}

	protected static function getBlockInfo(Shop $eShop): string {

		$h = s("Cet e-mail part chaque {day} à {hour}", ['day' => lcfirst(\util\DateUi::getDayName($eShop['emailOpenWeekday'])), 'hour' => substr($eShop['emailOpenTime'], 0, 5)]);

		if($eShop['emailOpen'] === FALSE) {
			return $h.' '.s("quand l'annonce des livraisons est activée.");
		}

		$restricted = ($eShop['limitCustomers'] !== [] or $eShop['limitGroups'] !== []);

		if($eShop['openCustomers'] === 0) {

			$h .= ' '.($restricted ?
				s("aux clients autorisés sur cette boutique qui acceptent vos e-mails.") :
				s("aux clients déjà livrés sur cette boutique qui acceptent vos e-mails."));

			return $h.' '.($restricted ?
				s("Aucun client n'est autorisé sur cette boutique, il ne partira pas.") :
				s("Aucun client n'a encore été livré sur cette boutique, il ne partira pas."));

		}

		$h .= ' '.($restricted ?
			p("au {value} client autorisé sur cette boutique qui accepte vos e-mails.", "aux {value} clients autorisés sur cette boutique qui acceptent vos e-mails.", $eShop['openRecipients']) :
			p("au {value} client déjà livré sur cette boutique qui accepte vos e-mails.", "aux {value} clients déjà livrés sur cette boutique qui acceptent vos e-mails.", $eShop['openRecipients']));

		$day = self::getDayMonth($eShop['openAt']);

		if($eShop['cDateNext']->empty()) {
			return $h.' '.s("Aucune livraison n'est à annoncer le {day}, il ne partira pas.", ['day' => $day]);
		}

		$dates = [];

		foreach($eShop['cDateNext'] as $eDate) {
			$dates[] = self::getDayMonth($eDate['deliveryDate']);
		}

		return $h.' '.p(
			"Prochain envoi le {day}, pour la livraison du {dates}.",
			"Prochain envoi le {day}, pour les livraisons du {dates}.",
			count($dates),
			['day' => $day, 'dates' => self::getList($dates)]
		);

	}

	protected static function getList(array $values): string {

		if(count($values) === 1) {
			return $values[0];
		}

		$last = array_pop($values);

		return s("{values} et du {last}", ['values' => implode(s(", du "), $values), 'last' => $last]);

	}

	/**
	 * L'état court, précédé de son icône, dans la colonne du résumé d'une livraison à venir (Q1 A).
	 */
	public static function getAnnounceSummary(array $announce): string {

		return '<span class="color-muted">'.match($announce['state']) {
			OpenLib::ANNOUNCED => \Asset::icon('envelope-check').' '.s("Annoncée le {value}", \util\DateUi::dayMonthShort($announce['at'])),
			OpenLib::PLANNED => \Asset::icon('envelope').' '.s("Envoi du {value}", \util\DateUi::dayMonthShort($announce['at'])),
			OpenLib::NONE => \Asset::icon('envelope-slash').' '.s("Aucun envoi")
		}.'</span>';

	}

	/**
	 * La phrase entière, sous la période de prise de commandes de la livraison dépliée.
	 */
	public static function getAnnounceInfo(array $announce): string {

		return \main\DesignUi::getCallout(
			'info',
			match($announce['state']) {
				OpenLib::ANNOUNCED => p(
					"E-mail d'ouverture des ventes envoyé le {at} à {value} client",
					"E-mail d'ouverture des ventes envoyé le {at} à {value} clients",
					$announce['recipients'],
					['at' => self::getDayMonthHour($announce['at'])]
				),
				OpenLib::PLANNED => s("E-mail d'ouverture des ventes prévu le {at}", ['at' => self::getDayMonthHour($announce['at'])]),
				OpenLib::NONE => s("Aucun e-mail d'ouverture des ventes n'annoncera cette livraison")
			}
		);

	}

	/**
	 * Le compte rendu d'un envoi parti (R-23), charte du produit comme la synthèse de fin de commandes.
	 */
	public static function getReport(Shop $eShop, \mail\Customize $eCustomize, \Collection $cCampaign, \Collection $cDate, \Collection $cDateEmpty): array {

		$eStructure = $eShop['structure'];

		$recipients = 0;
		$excluded = [];

		foreach($cCampaign as $eCampaign) {

			$recipients += $eCampaign['sent'];

			foreach($eCampaign['consent'] as $email) {
				$excluded[] = encode($email).' · '.s("n'accepte plus vos e-mails");
			}

			foreach($eCampaign['limited'] as $email) {
				$excluded[] = encode($email).' · '.s("limite de {value} e-mails en 6 jours atteinte", $eStructure->getContactLimit());
			}

		}

		$eCampaignFirst = $cCampaign->first();

		$facts = [
			s("Sujet") => encode($eCampaignFirst['subject']),
			s("Livraisons annoncées") => self::getDatesList($cDate),
			s("Destinataires") => $recipients
		];

		if($cDateEmpty->notEmpty()) {
			$facts[s("Livraisons sans produit, non annoncées")] = self::getDatesList($cDateEmpty);
		}

		$contentAfter = ($excluded === []) ?
			NULL :
			'<p><b>'.p("{value} adresse écartée", "{value} adresses écartées", count($excluded)).'</b><br/>'.implode('<br/>', $excluded).'</p>';

		return \main\MailSoftwareUi::format(
			p("E-mail d'ouverture des ventes envoyé à {value} client sur {shop}", "E-mail d'ouverture des ventes envoyé à {value} clients sur {shop}", $recipients, ['shop' => $eShop['name']]),
			'<p>'.s("Bonjour,").'</p><p>'.p(
				"L'e-mail d'ouverture des ventes de votre boutique <b>{shop}</b> est parti le {at} à <b>{value} client</b>.",
				"L'e-mail d'ouverture des ventes de votre boutique <b>{shop}</b> est parti le {at} à <b>{value} clients</b>.",
				$recipients,
				['shop' => encode($eShop['name']), 'at' => self::getDayMonthHour($eCampaignFirst['sentAt'])]
			).'</p>',
			facts: $facts,
			buttonLabel: ($cCampaign->count() === 1) ? s("Voir la campagne") : s("Voir les campagnes"),
			buttonUrl: ($cCampaign->count() === 1) ?
				\Lime::getUrl().'/selling/campaign:get?id='.$eCampaignFirst['id'] :
				\Lime::getUrl().\structure\StructureUi::urlCommunicationsCampaign($eStructure),
			contentAfter: $contentAfter,
			footer: FALSE
		);

	}

	/**
	 * L'avis d'un envoi qui avait des dates à annoncer et n'est pas parti (R-24), avec sa raison.
	 */
	public static function getNotice(Shop $eShop, string $sendAt, string $reason, \Collection $cDate, array $limit): array {

		$eStructure = $eShop['structure'];

		$arguments = ['shop' => encode($eShop['name']), 'at' => self::getDayMonthHour($sendAt)];

		$content = match($reason) {
			OpenLib::REASON_PRODUCT => s("L'e-mail d'ouverture des ventes de votre boutique <b>{shop}</b> prévu le {at} n'est pas parti, car aucune des livraisons à annoncer ne propose de produit.", $arguments),
			OpenLib::REASON_CUSTOMER => s("L'e-mail d'ouverture des ventes de votre boutique <b>{shop}</b> prévu le {at} n'est pas parti, car aucun client ne pouvait le recevoir.", $arguments),
			OpenLib::REASON_LATE => s("L'e-mail d'ouverture des ventes de votre boutique <b>{shop}</b> prévu le {at} n'est pas parti, car il n'a pas pu être envoyé dans l'heure prévue.", $arguments),
			OpenLib::REASON_LIMIT => s("L'e-mail d'ouverture des ventes de votre boutique <b>{shop}</b> prévu le {at} n'est pas parti, car il aurait dépassé la limite hebdomadaire de {value} e-mails de campagne.", $arguments + ['value' => $eStructure->getCampaignLimit()])
		};

		$facts = [
			s("Livraisons concernées") => self::getDatesList($cDate)
		];

		if($reason === OpenLib::REASON_LIMIT) {
			$facts[s("E-mails de campagne cette semaine")] = $limit['already'].' / '.$eStructure->getCampaignLimit();
			$facts[s("Destinataires")] = $limit['attempt'];
		}

		return \main\MailSoftwareUi::format(
			s("E-mail d'ouverture des ventes non envoyé sur {shop}", ['shop' => $eShop['name']]),
			'<p>'.s("Bonjour,").'</p><p>'.$content.'</p>',
			facts: $facts,
			buttonLabel: ($reason === OpenLib::REASON_LIMIT) ? s("Voir les campagnes") : s("Voir les livraisons"),
			buttonUrl: ($reason === OpenLib::REASON_LIMIT) ?
				\Lime::getUrl().\structure\StructureUi::urlCommunicationsCampaign($eStructure) :
				\Lime::getUrl().ShopUi::adminUrl($eStructure, $eShop),
			footer: FALSE
		);

	}

	protected static function getDatesList(\Collection $cDate): string {

		$dates = [];

		foreach($cDate as $eDate) {
			$dates[] = ucfirst(self::getDayMonth($eDate['deliveryDate']));
		}

		return implode('<br/>', $dates);

	}

}
?>
