<?php
namespace shop;

class MailUi {

	public static function getNewStructureSale(string $type, \selling\Sale $eSale, \Collection $cItem): array {

		$arguments = ['customer' => $eSale['customer']->getName()];

		$facts = [s("Boutique") => encode($eSale['shop']['name'])];

		if($eSale['shopDate']['deliveryDate'] === NULL) {

			$title = match($type) {
				'confirmed' => s("Commande de {customer} reçue", $arguments),
				'updated' => s("Commande de {customer} modifiée", $arguments),
			};

		} else {

			$arguments['date'] = \util\DateUi::numeric($eSale['shopDate']['deliveryDate']);

			$title = match($type) {
				'confirmed' => s("Commande de {customer} reçue pour une livraison le {date}", $arguments),
				'updated' => s("Commande de {customer} modifiée pour une livraison le {date}", $arguments),
			};

			$facts[s("Date de livraison")] = $arguments['date'];

		}

		// Le montant se calcule comme pour le client : hors taxes pour un professionnel
		// d'une ferme assujettie, toutes taxes sinon. getShopVariables() porte cette règle.
		$variables = \mail\CustomizeUi::getShopVariables(\mail\Customize::SHOP_CONFIRMED_NONE, $eSale, $cItem, FALSE);

		$facts[s("Montant de la commande")] = $variables['amount'];

		// D'après les seuls règlements de la vente du producteur, jamais ceux des autres producteurs de la commande
		if(
			$eSale['shop']['shared'] and
			$eSale->offsetExists('cPayment') and
			$eSale['cPayment']->find(fn(\payment\Payment $ePayment) => (
				$ePayment['status'] === \payment\Payment::PAID and
				$ePayment['method']['fqn'] === \payment\MethodLib::ONLINE_CARD
			))->notEmpty()
		) {
			$facts[s("Règlement")] = s("Payé par carte bancaire");
		}

		// Le sujet part en texte brut, le corps en HTML : le nom ne s'échappe que pour le second.
		$argumentsContent = ['customer' => encode($arguments['customer'])];

		$content = '<p>'.s("Bonjour,").'</p>';
		$content .= '<p>'.match($type) {
			'confirmed' => s("Vous avez reçu une commande de <b>{customer}</b>.", $argumentsContent),
			'updated' => s("Vous avez reçu une modification de commande de <b>{customer}</b>.", $argumentsContent),
		}.'</p>';

		$after = '<p><b>'.s("Contenu de la commande").'</b><br/>'.nl2br($variables['products']).'</p>';

		return \main\MailSoftwareUi::format(
			$title,
			$content,
			facts: $facts,
			quote: ($eSale['shopComment'] === NULL) ? NULL : \util\TextUi::multiline($eSale['shopComment']),
			buttonLabel: s("Voir la commande"),
			buttonUrl: \Lime::getUrl().'/vente/'.$eSale['id'],
			contentAfter: $after,
			footer: FALSE
		);

	}

	public static function getCancelStructureSale(\selling\Sale $eSale): array {

		$arguments = ['customer' => $eSale['customer']->getName()];

		$facts = [
			s("Numéro de commande") => encode($eSale['document']),
			s("Boutique") => encode($eSale['shop']['name']),
		];

		if($eSale['shopDate']['deliveryDate'] === NULL) {

			$title = s("Commande annulée de {customer}", $arguments);

		} else {

			$arguments['date'] = \util\DateUi::numeric($eSale['shopDate']['deliveryDate']);

			$title = s("Commande annulée de {customer} pour une livraison le {date}", $arguments);

			$facts[s("Date de livraison")] = $arguments['date'];

		}

		$content = '<p>'.s("Bonjour,").'</p>';
		// Le sujet part en texte brut, le corps en HTML : le nom ne s'échappe que pour le second.
		$content .= '<p>'.s("Votre client <b>{customer}</b> a annulé une commande.", ['customer' => encode($arguments['customer'])]).'</p>';

		return \main\MailSoftwareUi::format(
			$title,
			$content,
			facts: $facts,
			buttonLabel: s("Voir la commande"),
			buttonUrl: \Lime::getUrl().'/vente/'.$eSale['id'],
			footer: FALSE
		);

	}

	public static function getSaleUpdated(\selling\Sale $eSale, \Collection $cItem, bool $group, ?string $template = NULL): array {

		$eSale->expects([
			'shopPoint',
			'shop' => ['hasPayment', 'paymentOfflineHow', 'paymentTransferHow']
		]);

		if($eSale['shopPoint']->empty()) {
			return self::getSaleNone('updated', $eSale, $cItem, $group, $template);
		}

		return match($eSale['shopPoint']['type']) {
			Point::HOME => self::getSaleHome('updated', $eSale, $cItem, $group, $template),
			Point::PLACE => self::getSalePlace('updated', $eSale, $cItem, $group, $template)
		};

	}

	public static function getSaleConfirmed(\selling\Sale $eSale, \Collection $cItem, bool $group, ?string $template = NULL): array {

		$eSale->expects([
			'shopPoint',
			'shop' => ['hasPayment', 'paymentOfflineHow', 'paymentTransferHow']
		]);

		if($eSale['shopPoint']->empty()) {
			return self::getSaleNone('confirmed', $eSale, $cItem, $group, $template);
		}

		return match($eSale['shopPoint']['type']) {
			Point::HOME => self::getSaleHome('confirmed', $eSale, $cItem, $group, $template),
			Point::PLACE => self::getSalePlace('confirmed', $eSale, $cItem, $group, $template)
		};

	}

	protected static function getSharedName(\selling\Sale $eSale, bool $group = TRUE): ?string {

		// Un mail groupé couvre les commandes de plusieurs fermes : l'en-tête porte alors le
		// nom de la boutique, sans bandeau ni logo, qui appartiennent à une ferme seule.
		return ($eSale['shop']['shared'] and $group) ? $eSale['shop']['name'] : NULL;

	}

	protected static function getSaleNone(string $type, \selling\Sale $eSale, \Collection $cItem, bool $group, ?string $template = NULL): array {

		$template ??= \mail\CustomizeUi::getDefaultTemplate(\mail\Customize::SHOP_CONFIRMED_NONE, $eSale);
		$variables = \mail\CustomizeUi::getShopVariables(\mail\Customize::SHOP_CONFIRMED_NONE, $eSale, $cItem, $group);

		if($eSale['shopDate']['deliveryDate'] !== NULL) {

			$arguments = $group ?
				[
					'date' => \util\DateUi::numeric($eSale['shopDate']['deliveryDate'])
				] : [
					'id' => $eSale['document'],
					'date' => \util\DateUi::numeric($eSale['shopDate']['deliveryDate'])
				];

			$title = match($type) {
				'confirmed' => $group ? s("Commande validée pour le {date}", $arguments) : s("Commande n°{id} validée pour le {date}", $arguments),
				'updated' => $group ? s("Commande modifiée pour le {date}", $arguments) : s("Commande n°{id} modifiée pour le {date}", $arguments),
			};

		} else {

			$title = match($type) {
				'confirmed' => s("Confirmation de commande"),
				'updated' => s("Confirmation de la modification de commande"),
			};

		}

		$blocks = \mail\CustomizeUi::getShopBlocks(\mail\Customize::SHOP_CONFIRMED_NONE, $eSale, $cItem, $group, $variables);

		return \main\MailStructureUi::formatTemplate($eSale['shop']['structure'], $title, $template, $variables, $blocks, self::getSharedName($eSale, $group));

	}

	protected static function getSaleHome(string $type, \selling\Sale $eSale, \Collection $cItem, bool $group, ?string $template = NULL): array {

		$template ??= \mail\CustomizeUi::getDefaultTemplate(\mail\Customize::SHOP_CONFIRMED_HOME, $eSale);
		$variables = \mail\CustomizeUi::getShopVariables(\mail\Customize::SHOP_CONFIRMED_HOME, $eSale, $cItem, $group);

		if($eSale['shopDate']['deliveryDate'] !== NULL) {

			$arguments = $group ?
				[
					'date' => \util\DateUi::numeric($eSale['shopDate']['deliveryDate'])
				] :
				[
					'id' => $eSale['document'],
					'date' => \util\DateUi::numeric($eSale['shopDate']['deliveryDate'])
				];

			$title = match($type) {
				'confirmed' => $group ? s("Commande validée pour une livraison le {date}", $arguments) : s("Commande n°{id} validée pour une livraison le {date}", $arguments),
				'updated' => $group ? s("Commande modifiée pour une livraison le {date}", $arguments) : s("Commande n°{id} modifiée pour une livraison le {date}", $arguments),
			};

		} else {

			$title = match($type) {
				'confirmed' => s("Confirmation de commande"),
				'updated' => s("Confirmation de la modification de commande"),
			};

		}

		$blocks = \mail\CustomizeUi::getShopBlocks(\mail\Customize::SHOP_CONFIRMED_HOME, $eSale, $cItem, $group, $variables);

		return \main\MailStructureUi::formatTemplate($eSale['shop']['structure'], $title, $template, $variables, $blocks, self::getSharedName($eSale, $group));

	}

	protected static function getSalePlace(string $type, \selling\Sale $eSale, \Collection $cItem, bool $group, ?string $template = NULL): array {

		$template ??= \mail\CustomizeUi::getDefaultTemplate(\mail\Customize::SHOP_CONFIRMED_PLACE, $eSale);
		$variables = \mail\CustomizeUi::getShopVariables(\mail\Customize::SHOP_CONFIRMED_PLACE, $eSale, $cItem, $group);

		if($eSale['shopDate']['deliveryDate'] !== NULL) {

			$arguments = $group ?
				[
					'date' => \util\DateUi::numeric($eSale['shopDate']['deliveryDate'])
				] :
				[
					'id' => $eSale['document'],
					'date' => \util\DateUi::numeric($eSale['shopDate']['deliveryDate'])
				];

			$title = match($type) {
				'confirmed' => $group ? s("Commande validée pour un retrait le {date}", $arguments) : s("Commande n°{id} validée pour un retrait le {date}", $arguments),
				'updated' => $group ? s("Commande modifiée pour un retrait le {date}", $arguments) : s("Commande n°{id} modifiée pour un retrait le {date}", $arguments),
			};

		} else {

			$title = match($type) {
				'confirmed' => s("Confirmation de commande"),
				'updated' => s("Confirmation de la modification de commande"),
			};

		}

		$blocks = \mail\CustomizeUi::getShopBlocks(\mail\Customize::SHOP_CONFIRMED_PLACE, $eSale, $cItem, $group, $variables);

		return \main\MailStructureUi::formatTemplate($eSale['shop']['structure'], $title, $template, $variables, $blocks, self::getSharedName($eSale, $group));

	}

	public static function getSaleCanceled(\selling\Sale $eSale): array {

		if($eSale['cPayment']->count() === 1 and $eSale['cPayment']->first()['method']['fqn'] === \payment\MethodLib::TRANSFER) {
				$payment = s("Vous ne serez donc pas facturé du montant de cette commande.")."\n";
		} else {
				$payment = '';
		}

		if($eSale['shop']->isPersonal()) {

			$title = s("Commande n°{id} annulée", ['id' => $eSale['document']]);

			$before = s("Bonjour,")."\n\n".s("Votre commande a bien été annulée.");

			$items = [
				[s("Commande"), s("n°{id}", ['id' => $eSale['document']])],
				[s("Montant"), \util\TextUi::money($eSale['priceIncludingVat'])],
			];

			$after = s("À bientôt,")."\n".encode($eSale['shop']['structure']['name']);

		} else {

			$title = s("Commande annulée");

			$before = s("Bonjour,")."\n\n".s("Votre commande a bien été annulée.");

			// Sur une boutique partagée, la commande est répartie entre plusieurs fermes :
			// afficher un montant ici risquerait de ne montrer qu'une part. La date de
			// livraison est ce qui identifie la commande pour le client.
			$items = [
				[s("Livraison initialement prévue"), \util\DateUi::numeric($eSale['shopDate']['deliveryDate'])],
			];

			$after = s("À bientôt,")."\n".s("Vos producteurs");

		}

		$text = \main\MailStructureUi::toText($before)."\n\n";
		$text .= \main\MailStructureUi::getItemsText($items);
		$text .= "\n".$payment.\main\MailStructureUi::toText($after);

		$rows = \main\MailStructureUi::getText(nl2br($before));
		$rows .= \main\MailStructureUi::getItems($items);

		if($payment !== '') {
			$rows .= \main\MailStructureUi::getText(nl2br(trim($payment)));
		}

		$rows .= \main\MailStructureUi::getText(nl2br($after));

		return \main\MailStructureUi::formatRows($eSale['shop']['structure'], $title, $text, $rows, self::getSharedName($eSale));

	}

	public static function getSaleMarketTicket(\selling\Sale $eSale): array {

		$title = s("Votre achat du {date}", ['date' => \util\DateUi::numeric($eSale['statusAt'], \util\DateUi::DATE)]);

		$before = s("Bonjour,")."\n\n".s("Voici en pièce jointe le reçu de votre achat.");

		$items = [
			[s("Date de l'achat"), \util\DateUi::numeric($eSale['statusAt'], \util\DateUi::DATE_HOUR_MINUTE)],
			[s("Montant"), \util\TextUi::money($eSale['priceIncludingVat'])],
		];

		$after = s("Merci pour votre visite et à bientôt,")."\n".encode($eSale['structure']['name']);

		$text = \main\MailStructureUi::toText($before)."\n\n";
		$text .= \main\MailStructureUi::getItemsText($items);
		$text .= "\n".\main\MailStructureUi::toText($after);

		$rows = \main\MailStructureUi::getText(nl2br($before));
		$rows .= \main\MailStructureUi::getItems($items);
		$rows .= \main\MailStructureUi::getText(nl2br($after));

		return \main\MailStructureUi::formatRows($eSale['structure'], $title, $text, $rows);

	}

	public static function getCardSaleFailed(\selling\Sale $eSale, bool $test = FALSE): array {

		$title = s("Le paiement de la commande n°{id} a échoué", ['id' => $eSale['document']]);

		if($test) {
			$link = LIME_URL;
		} else {
			$link = \shop\ShopUi::paymentUrl($eSale['shop'], $eSale['shopDate'], $eSale);
		}

		$arguments = [
			'id' => $eSale['document'],
			'structure' => encode($eSale['structure']['name']),
			'amount' => \util\TextUi::money($eSale['priceIncludingVat']),
		];

		$before = s("Bonjour,")."\n\n";
		$before .= s("Votre paiement par carte bancaire d'un montant de {amount} pour la commande n°{id} a échoué.", $arguments)."\n";
		$before .= s("Votre commande n'a donc pas été validée et votre compte n'a pas été débité.");

		$after = s("Merci et à bientôt,")."\n".$arguments['structure'];

		$text = \main\MailStructureUi::toText($before)."\n\n";
		$text .= s("Vous pouvez tenter de payer à nouveau cette commande en cliquant sur ce lien :")."\n".$link."\n\n";
		$text .= \main\MailStructureUi::toText($after);

		$rows = \main\MailStructureUi::getText(nl2br($before));
		$rows .= \main\MailStructureUi::getAction(s("Retenter un paiement"), $link);
		$rows .= \main\MailStructureUi::getText(nl2br($after));

		return \main\MailStructureUi::formatRows($eSale['structure'], $title, $text, $rows);

	}

	/**
	 * Le client d'une commande collective que la carte n'a pas validée (`SharedPaymentLib::expire()`). `$cEntry` porte
	 * une entrée par paiement, dans l'ordre : la structure qui l'encaisse, ce qui en reste ouvert (`sharedUnwound`),
	 * son montant (`sharedAmount`), si son producteur a délié son compte (`sharedUnlinked`) et s'il quitte Ouvretaferme
	 * (`sharedLeft`). La structure de la boutique porte `sharedLeft` quand c'est l'organisatrice qui quitte Ouvretaferme.
	 */
	public static function getSharedCardUnwound(\selling\Sale $eSale, \Collection $cEntry): array {

		$title = s("Votre commande n'a pas été validée");

		// Un paragraphe par phrase, séparés d'une ligne vide comme dans le courriel de la commande
		$paragraphs = [s("Bonjour,"), ...self::getSharedCardUnwoundLines($eSale['shop']['structure'], $cEntry)];

		$items = [];

		if($eSale['shopDate']['deliveryDate'] !== NULL) {
			$items[] = [s("Livraison initialement prévue"), \util\DateUi::numeric($eSale['shopDate']['deliveryDate'])];
		}

		$items[] = [s("Montant de la commande"), self::getAmount($eSale)];

		$after = s("À bientôt,")."\n".s("Vos producteurs");

		$text = \main\MailStructureUi::toText(implode("\n\n", $paragraphs))."\n\n";
		$text .= \main\MailStructureUi::getItemsText($items);
		$text .= "\n".\main\MailStructureUi::toText($after);

		$rows = \main\MailStructureUi::getText(nl2br(implode("\n\n", $paragraphs)));

		$rows .= \main\MailStructureUi::getItems($items);
		$rows .= \main\MailStructureUi::getText(nl2br($after));

		return \main\MailStructureUi::formatRows($eSale['shop']['structure'], $title, $text, $rows, self::getSharedName($eSale));

	}

	/**
	 * Le client de la même commande, quand la part due d'une souscription d'AMAP reste à régler
	 * (`SaleLib::keepSubscriptionDue()`) : ses achats en plus sont retirés et son panier reste dû. `$cSaleKept` porte
	 * les ventes gardées, chacune avec son producteur et les contrats de ses paniers (`contracts`), `$cItemRemoved`
	 * les lignes retirées de toute la commande. Une part restée ouverte chez un autre producteur, ou une structure qui
	 * quitte Ouvretaferme, se dit comme dans `getSharedCardUnwound()`.
	 */
	public static function getSharedCardSubscriptionKept(\selling\Sale $eSale, \Collection $cEntry, \Collection $cSaleKept, \Collection $cItemRemoved): array {

		$title = s("Vos achats en plus ont été retirés de votre commande");

		$eSaleKept = $cSaleKept->first();

		if($cSaleKept->count() === 1 and count($eSaleKept['contracts']) === 1) {
			$due = s("Votre panier {contract} de {producer} reste dû. Vous le réglez comme prévu dans votre contrat.", [
				'contract' => encode($eSaleKept['contracts'][0]),
				'producer' => encode($eSaleKept['structure']['name'])
			]);
		} else {
			$due = s("Vos paniers de {producers} restent dus. Vous les réglez comme prévu dans vos contrats.", [
				'producers' => self::getNames($cSaleKept->makeArray(fn(\selling\Sale $eSaleKept) => encode($eSaleKept['structure']['name'])))
			]);
		}

		$cEntryOpen = $cEntry->find(fn(\structure\Structure $eStructure) => $eStructure['sharedUnwound'] !== '');

		$paragraphs = [
			s("Bonjour,"),
			s("Le paiement par carte de vos achats en plus n'a pas abouti. Ils ont été retirés de votre commande."),
			$due,
			...self::getSharedCardOpenLines($eSale['shop']['structure'], $cEntryOpen),
			...self::getSharedCardLeftLines($eSale['shop']['structure'], $cEntry)
		];

		$items = [];

		if($eSale['shopDate']['deliveryDate'] !== NULL) {
			$items[] = [s("Livraison"), \util\DateUi::numeric($eSale['shopDate']['deliveryDate'])];
		}

		// Les achats sans leurs ingrédients, la quantité écrite comme dans le courriel de la commande
		$removed = array_map(
			fn(array $item) => $item[1].' × '.$item[0],
			\mail\CustomizeUi::getShopItems($cItemRemoved->find(fn(\selling\Item $eItem) => $eItem['ingredientOf']->empty()))
		);

		$items[] = [s("Achats retirés"), implode('<br/>', $removed)];

		foreach($cSaleKept as $eSaleKept) {

			$amount = self::getAmount($eSaleKept);

			// Plusieurs paniers : chaque montant dit le producteur à qui il se règle
			if($cSaleKept->count() > 1) {
				$amount = s("{amount} à {producer}", ['amount' => $amount, 'producer' => encode($eSaleKept['structure']['name'])]);
			}

			$items[] = [s("Reste à régler"), $amount];

		}

		$after = s("À bientôt,")."\n".s("Vos producteurs");

		$text = \main\MailStructureUi::toText(implode("\n\n", $paragraphs))."\n\n";
		$text .= \main\MailStructureUi::getItemsText($items);
		$text .= "\n".\main\MailStructureUi::toText($after);

		$rows = \main\MailStructureUi::getText(nl2br(implode("\n\n", $paragraphs)));

		$rows .= \main\MailStructureUi::getItems($items);
		$rows .= \main\MailStructureUi::getText(nl2br($after));

		return \main\MailStructureUi::formatRows($eSale['shop']['structure'], $title, $text, $rows, self::getSharedName($eSale));

	}

	// Comme dans le courriel de la commande : hors taxes pour un professionnel d'une ferme assujettie
	private static function getAmount(\selling\Sale $eSale): string {

		if($eSale['hasVat'] and $eSale['type'] === \selling\Sale::PRO) {
			return \util\TextUi::money($eSale['priceExcludingVat']).' '.$eSale->getTaxes();
		}

		return \util\TextUi::money($eSale['priceIncludingVat']);

	}

	// « A, B et C »
	private static function getNames(array $names): string {

		$last = array_pop($names);

		return ($names === []) ? $last : s("{list} et {last}", ['list' => implode(', ', $names), 'last' => $last]);

	}

	private static function getSharedCardUnwoundLines(\structure\Structure $eStructureOrganizer, \Collection $cEntry): array {

		$cEntryOpen = $cEntry->find(fn(\structure\Structure $eStructure) => $eStructure['sharedUnwound'] !== '');

		if($cEntryOpen->empty()) {

			$lines = [s("Les paiements de cette commande ont été annulés ou remboursés.")];

			foreach($cEntry->find(fn(\structure\Structure $eStructure) => ($eStructure['sharedUnlinked'] and $eStructure['sharedLeft'] === FALSE)) as $eStructure) {
				$lines[] = s("La commande n'a pas pu être validée parce que {structure} ne peut plus recevoir de paiement par carte.", ['structure' => encode($eStructure['name'])]);
			}

			return array_merge($lines, self::getSharedCardLeftLines($eStructureOrganizer, $cEntry));

		}

		// Sans autre part annulée ou remboursée, la phrase n'aurait pas d'objet (arbitrage 13 de L4-suites)
		$lines = ($cEntryOpen->count() < $cEntry->count()) ? [s("Les paiements des autres producteurs ont été annulés ou remboursés.")] : [];

		return array_merge($lines, self::getSharedCardOpenLines($eStructureOrganizer, $cEntryOpen), self::getSharedCardLeftLines($eStructureOrganizer, $cEntry));

	}

	// Une phrase par part restée ouverte : le client sait à qui s'adresser s'il a été débité
	private static function getSharedCardOpenLines(\structure\Structure $eStructureOrganizer, \Collection $cEntryOpen): array {

		$lines = [];

		foreach($cEntryOpen as $eStructure) {

			$arguments = [
				'structure' => encode($eStructure['name']),
				'amount' => \util\TextUi::money($eStructure['sharedAmount'])
			];

			// Un producteur qui quitte Ouvretaferme ne répond plus de sa part : le client s'adresse à l'organisatrice (arbitrage 18 de L4-suites)
			if($eStructure['sharedLeft'] and $eStructure->is($eStructureOrganizer) === FALSE) {

				$arguments['organizer'] = encode($eStructureOrganizer['name']);

				$lines[] = match($eStructure['sharedUnwound']) {
					'unread' => s("Le paiement destiné à {structure} n'a pas pu être vérifié. Si votre relevé bancaire montre un débit de {amount}, contactez {organizer}, qui organise cette boutique.", $arguments),
					'refundFailed' => s("Le remboursement du paiement destiné à {structure} n'a pas abouti. Si votre relevé bancaire montre un débit de {amount}, contactez {organizer}, qui organise cette boutique.", $arguments),
				};

			} else {

				$lines[] = match($eStructure['sharedUnwound']) {
					'unread' => s("Le paiement destiné à {structure} n'a pas pu être vérifié. Si votre relevé bancaire montre un débit de {amount}, contactez ce producteur pour qu'il vous rembourse.", $arguments),
					'refundFailed' => s("Le remboursement du paiement destiné à {structure} n'a pas abouti. Si votre relevé bancaire montre un débit de {amount}, contactez ce producteur pour qu'il vous rembourse.", $arguments),
				};

			}

		}

		return $lines;

	}

	// Une seule structure s'en va à la fois : l'organisatrice, qui peut aussi encaisser une part, ou un producteur
	private static function getSharedCardLeftLines(\structure\Structure $eStructureOrganizer, \Collection $cEntry): array {

		if($eStructureOrganizer['sharedLeft']) {
			return [s("La commande n'a pas pu être validée parce que {structure}, qui organise cette boutique, a quitté Ouvretaferme.", ['structure' => encode($eStructureOrganizer['name'])])];
		}

		$lines = [];

		foreach($cEntry->find(fn(\structure\Structure $eStructure) => $eStructure['sharedLeft']) as $eStructure) {
			$lines[] = s("La commande n'a pas pu être validée parce que {structure} a quitté Ouvretaferme.", ['structure' => encode($eStructure['name'])]);
		}

		return $lines;

	}

	// L'organisatrice de la boutique, pour la même commande que `getSharedCardUnwound()`
	public static function getSharedCardUnwoundOrganizer(\selling\Sale $eSale, \Collection $cEntry): array {

		$arguments = ['customer' => $eSale['customer']->getName()];

		$title = s("Commande de {customer} non validée", $arguments);

		$customer = ['customer' => encode($arguments['customer'])];

		$open = $cEntry->find(fn(\structure\Structure $eStructure) => $eStructure['sharedUnwound'] !== '')->count();

		// Sans autre part annulée ou remboursée, la commande n'a pas d'« autres paiements » (arbitrage 13 de L4-suites)
		if($open === 0) {
			$lines = [s("La commande de <b>{customer}</b> n'a pas été validée, et ses paiements par carte ont été annulés ou remboursés.", $customer)];
		} else if($open < $cEntry->count()) {
			$lines = [s("La commande de <b>{customer}</b> n'a pas été validée, et ses autres paiements par carte ont été annulés ou remboursés.", $customer)];
		} else {
			$lines = [s("La commande de <b>{customer}</b> n'a pas été validée.", $customer)];
		}

		foreach($cEntry as $eStructure) {

			$argumentsStructure = ['structure' => encode($eStructure['name'])];

			if($eStructure['sharedUnwound'] !== '') {
				$lines[] = match($eStructure['sharedUnwound']) {
					'unread' => $eStructure['sharedUnlinked'] ?
						s("Le paiement destiné à {structure} n'a pas pu être vérifié, parce que ce producteur ne peut plus recevoir de paiement par carte.", $argumentsStructure) :
						s("Le paiement destiné à {structure} n'a pas pu être vérifié auprès de Stripe.", $argumentsStructure),
					'refundFailed' => s("Le remboursement du paiement destiné à {structure} n'a pas abouti.", $argumentsStructure),
				};
			} else if($eStructure['sharedUnlinked'] and $eStructure['sharedLeft'] === FALSE) {
				$lines[] = s("{structure} ne peut plus recevoir de paiement par carte.", $argumentsStructure);
			}

			// L'organisatrice qui s'en va reçoit ce courriel : elle n'y lit pas son propre départ (arbitrage 19 de L4-suites)
			if($eStructure['sharedLeft'] and $eStructure->is($eSale['shop']['structure']) === FALSE) {

				$lines[] = s("La commande n'a pas pu être validée parce que {structure} a quitté Ouvretaferme.", $argumentsStructure);

				// Le client lit qu'il contacte l'organisatrice pour la part restée ouverte de ce producteur (arbitrage 18 de L4-suites)
				if($eStructure['sharedUnwound'] !== '') {
					$lines[] = s("Nous avons demandé à <b>{customer}</b> de vous contacter si son relevé bancaire montre un débit de {amount}.", $customer + ['amount' => \util\TextUi::money($eStructure['sharedAmount'])]);
				}

			}

		}

		$content = '<p>'.s("Bonjour,").'</p>';

		foreach($lines as $line) {
			$content .= '<p>'.$line.'</p>';
		}

		return \main\MailSoftwareUi::format(
			$title,
			$content,
			facts: self::getSharedFacts($eSale),
			footer: FALSE
		);

	}

	// L'organisatrice de la boutique, quand la carte a débité une commande après sa date de livraison
	public static function getSharedCardPaidLate(\selling\Sale $eSale): array {

		$arguments = ['customer' => $eSale['customer']->getName()];

		$title = s("Commande de {customer} réglée après la livraison", $arguments);

		$content = '<p>'.s("Bonjour,").'</p>';
		$content .= '<p>'.s("Le paiement par carte de la commande de <b>{customer}</b> a abouti après la date de livraison. La commande est validée, et chaque producteur a reçu sa part.", ['customer' => encode($arguments['customer'])]).'</p>';

		return \main\MailSoftwareUi::format(
			$title,
			$content,
			facts: self::getSharedFacts($eSale),
			footer: FALSE
		);

	}

	private static function getSharedFacts(\selling\Sale $eSale): array {

		$facts = [s("Boutique") => encode($eSale['shop']['name'])];

		if($eSale['shopDate']['deliveryDate'] !== NULL) {
			$facts[s("Date de livraison")] = \util\DateUi::numeric($eSale['shopDate']['deliveryDate']);
		}

		return $facts;

	}

	/**
	 * Le lien mène à la boutique sous la structure qui reçoit l'e-mail, vide pour celle qui porte la boutique : un
	 * producteur d'une boutique partagée n'ouvre pas l'écran de la structure qui la porte, dont il n'est pas membre.
	 */
	public static function getOrderEnd(Date $eDate, \structure\Structure $eStructure, array $sales, \Collection $cItem): array {

		$arguments = [
			'shop' => encode($eDate['shop']['name']),
			'date' => \util\DateUi::numeric($eDate['deliveryDate']),
		];

		$url = \Lime::getUrl().ShopUi::adminDateUrl($eStructure->empty() ? $eDate['structure'] : $eStructure, $eDate);

		if($sales['number'] === 0) {

			$content = '<p>'.s("Bonjour,").'</p>';
			$content .= '<p>'.s("Vous n'avez pas reçu de commande pour la livraison du {date} sur votre boutique <b>{shop}</b>.", $arguments).'</p>';

			return \main\MailSoftwareUi::format(
				s("Pas de commande pour le {date} sur {shop}", $arguments),
				$content,
				footer: FALSE
			);

		}

		$hasVat = $eDate['structure']->conf()['hasVat'];

		$price = \util\TextUi::money($eDate['type'] === Date::PRO ? $sales['priceExcludingVat'] : $sales['priceIncludingVat']);

		if($hasVat and $eDate['type'] === Date::PRO) {
			$price .= ' '.\selling\CustomerUi::getTaxes(Date::PRO);
		}

		$content = '<p>'.s("Bonjour,").'</p>';
		$content .= '<p>'.p(
			"Vous avez reçu <b>{value} commande</b> pour la livraison du {date} sur votre boutique <b>{shop}</b>.",
			"Vous avez reçu <b>{value} commandes</b> pour la livraison du {date} sur votre boutique <b>{shop}</b>.",
			$sales['number'],
			$arguments
		).'</p>';

		$after = '<p><b>'.s("Vos clients ont commandé").'</b><br/>'.nl2br(\mail\CustomizeUi::getShopProducts($cItem)).'</p>';

		return \main\MailSoftwareUi::format(
			p("✅ {value} commande pour le {date} sur {shop}", "✅ {value} commandes pour le {date} sur {shop}", $sales['number'], $arguments),
			$content,
			facts: [
				s("Nombre de commandes") => $sales['number'],
				s("Montant total") => $price,
			],
			buttonLabel: s("Voir la vente"),
			buttonUrl: $url,
			contentAfter: $after,
			footer: FALSE
		);

	}

}
?>
