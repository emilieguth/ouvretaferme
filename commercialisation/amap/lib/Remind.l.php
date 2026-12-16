<?php
namespace amap;

/**
 * Les rappels qui viennent à l'adhérent par e-mail, réglés par le bureau dans « Rappels aux
 * adhérents » (G9-31, planche glacon-9 thème 12). Le rappel de permanence, plus ancien, reste dans
 * `DutyLib::remind()`, que la passe des règlements précède dans le même passage.
 *
 * Chaque envoi réserve sa date avant de partir, par un `UPDATE` gardé par `IS NULL` : un cron rejoué
 * ou deux crons simultanés ne trouvent plus rien à réserver, donc n'envoient pas une seconde fois. Un
 * envoi qui échoue après la réservation est perdu plutôt que doublé (arbitrage sur G9-31, H6).
 */
class RemindLib {

	/** La relance des impayés : les distributions passées depuis au moins, et au plus, ce nombre de jours. */
	public const UNPAID_DAYS = [7, 30];

	/**
	 * Le délai, en heures, dont une vente peut retarder sur sa naissance : la tâche des ventes passe à chaque
	 * heure pleine (`page/cron/sale.p.php`, `main/main/conf/crontab/prod`), et une vente dont la naissance
	 * vient de passer n'est donc pas encore créée.
	 */
	public const SALE_TASK_HOURS = 1;

	/**
	 * La passe de l'e-mail de la distribution, sur chaque AMAP qui l'a réglée et dont les rappels sont
	 * allumés : un seul e-mail par adhérent et par distribution, envoyé le nombre de jours du réglage
	 * avant elle, qui dit ce qu'il y retire chez chaque producteur et ce qu'il peut encore y commander.
	 *
	 * Les rappels éteints gardent leurs délais (`Configuration::FEATURES`), d'où le filtre sur la
	 * fonctionnalité en plus de celui sur le délai, comme le rappel de permanence (`DutyLib::remind()`).
	 * Les deux autres passes de la rubrique le lisent de même.
	 *
	 * @return int le nombre d'e-mails partis
	 */
	public static function remindDistribution(): int {

		$cConfiguration = Configuration::model()
			->select(['amap' => \structure\StructureElement::getSelection(), 'features', 'remindDistributionDays'])
			->whereRemindDistributionDays('!=', NULL)
			->getCollection()
			->find(fn(Configuration $eConfiguration) => $eConfiguration->hasFeature('remind'));

		$sent = 0;

		foreach($cConfiguration as $eConfiguration) {
			$sent += self::remindDistributionByAmap($eConfiguration);
		}

		return $sent;

	}

	/**
	 * La passe pour une AMAP qui l'a réglée : chaque distribution de la fenêtre se réserve, puis chaque
	 * adhérent qui y a quelque chose à retirer ou à commander reçoit son e-mail.
	 */
	public static function remindDistributionByAmap(Configuration $eConfiguration): int {

		$eStructureAmap = $eConfiguration['amap'];

		$sent = 0;

		$eCustomize = \mail\CustomizeLib::getByType($eStructureAmap, Configuration::CUSTOMIZE_REMIND_DISTRIBUTION);

		foreach(self::getDistributionDue($eConfiguration) as $eDistribution) {

			if(DistributionLib::reserveDistributionEmail($eDistribution) === FALSE) {
				continue;
			}

			foreach(self::getDistributionRecipients($eConfiguration, $eDistribution) as $eDistributionHome) {

				$eCustomer = $eDistributionHome['eCustomer'];

				new \mail\SendLib()
					->setStructure($eStructureAmap)
					->setCustomer($eCustomer)
					->setFromName($eStructureAmap['name'])
					->setTo($eCustomer['email'])
					->setReplyTo($eStructureAmap['legalEmail'])
					->setContent(...MailUi::getDistributionRemindMail($eDistributionHome, $eCustomize))
					->send();

				$sent++;

			}

		}

		return $sent;

	}

	/**
	 * Les distributions dont l'e-mail est à envoyer : actives, entre aujourd'hui et le délai du réglage,
	 * et pas encore annoncées. Une fenêtre et non le seul jour du délai, comme celle des règlements
	 * (`getPaymentDue()`) : une passe manquée se rattrape à la suivante, tant que la distribution n'est
	 * pas passée.
	 */
	public static function getDistributionDue(Configuration $eConfiguration): \Collection {

		return DistributionLib::getByAmapBetween($eConfiguration['amap'], \Clock::date(), DutyLib::getWindowEnd($eConfiguration['remindDistributionDays']))
			->find(fn(Distribution $eDistribution) => $eDistribution['distributionEmailedAt'] === NULL);

	}

	/**
	 * Les adhérents à qui écrire pour cette distribution, chacun avec la carte de la date de son espace
	 * (`SubscriptionDistributionLib::getHome()`), rangée par producteur (`groupHomeByProducer()`) :
	 * l'e-mail dit ce que la carte montre, et son bouton y mène.
	 *
	 * Un adhérent reçoit l'e-mail quand il retire ce jour-là un panier ou une commande, ou qu'une de ses
	 * commandes par date se passe encore. Celui dont tous les paniers du jour sont absents ou reportés
	 * ne reçoit rien, ni celui qui a arrêté l'e-mail (`RemindStop`), ni une fiche désactivée ou sans
	 * adresse.
	 *
	 * La carte se lit toujours avec la fiche du destinataire : d'une souscription partagée un jeudi sur
	 * deux, chacun ne lit que ses jeudis, et une commande ne se propose qu'à son titulaire. Elle
	 * retombe sur la première date à venir quand la fiche n'a rien à la date demandée : celle-là n'est
	 * pas la distribution réservée, et rien ne part.
	 *
	 * @return array<int, Distribution> par identifiant de client
	 */
	public static function getDistributionRecipients(Configuration $eConfiguration, Distribution $eDistribution): array {

		$eStructureAmap = $eConfiguration['amap'];

		$recipients = [];

		foreach(self::getDistributionCustomers($eStructureAmap) as $eCustomer) {

			$eDistributionHome = SubscriptionDistributionLib::getHome(
				SubscriptionLib::getRunningByAmapAndCustomer($eStructureAmap, $eCustomer),
				$eDistribution['shopDate']['deliveryDate'],
				$eCustomer
			);

			if($eDistributionHome->is($eDistribution) === FALSE) {
				continue;
			}

			self::groupHomeByProducer($eDistributionHome);

			if($eDistributionHome['picks'] === FALSE) {
				continue;
			}

			$eDistributionHome['eConfiguration'] = $eConfiguration;
			$eDistributionHome['eCustomer'] = $eCustomer;
			$eDistributionHome['stopKey'] = RemindStopLib::getStopKey($eCustomer);

			$recipients[$eCustomer['id']] = $eDistributionHome;

		}

		return $recipients;

	}

	/**
	 * Les adhérents de l'AMAP à qui l'e-mail peut partir : titulaires et seconds adhérents d'une
	 * souscription signée ou résiliée chez un de ses producteurs, dont la fiche est active et porte une
	 * adresse, hors ceux qui ont arrêté l'e-mail. Ce que chacun a ce jour-là se lit ensuite sur sa carte.
	 */
	private static function getDistributionCustomers(\structure\Structure $eStructureAmap): \Collection {

		$propertiesCustomer = ['firstName', 'lastName', 'name', 'email', 'status', 'structure'];

		$cSubscription = Subscription::model()
			->select([
				'id',
				'customer' => $propertiesCustomer,
				'customerSecond' => $propertiesCustomer
			])
			->join(Contract::model(), 'm1.contract = m2.id')
			->join(Producer::model(), 'm2.producer = m3.id')
			->where('m3.amap', $eStructureAmap)
			->where('m1.status', 'IN', [Subscription::SIGNED, Subscription::CANCELED])
			->getCollection();

		$stopped = RemindStopLib::getCustomersByAmap($eStructureAmap);

		$cCustomer = new \Collection();

		foreach($cSubscription as $eSubscription) {

			foreach([$eSubscription['customer'], $eSubscription['customerSecond']] as $eCustomer) {

				if(
					$eCustomer->empty() or
					$eCustomer['email'] === NULL or
					$eCustomer['status'] !== \selling\Customer::ACTIVE or
					in_array($eCustomer['id'], $stopped, TRUE)
				) {
					continue;
				}

				$cCustomer[$eCustomer['id']] = $eCustomer;

			}

		}

		$cCustomer->sort(['id' => SORT_ASC]);

		return $cCustomer;

	}

	/**
	 * La carte de la date rangée pour l'e-mail : sur chaque point de retrait (`cPointHome`), son
	 * adresse et les producteurs qui y servent l'adhérent (`cProducerHome`), chacun avec ses lignes
	 * (`cSubscriptionDistribution`), ses commandes encore ouvertes (`cSubscriptionOrder`), et s'il
	 * porte plusieurs contrats pour lui ce jour-là (`severalContracts`) : ses rangées nomment alors le
	 * leur. Chaque ligne dit si son panier se retire ce jour-là (`served`).
	 *
	 * Les producteurs chez qui quelque chose se retire ou se commande viennent d'abord, ceux dont les
	 * paniers sont absents ou reportés ensuite, chaque groupe dans l'ordre de la carte.
	 *
	 * La distribution porte les producteurs qui livrent ce jour-là sans rien pour lui
	 * (`cProducerOther`), et si l'adhérent y retire ou peut y commander quelque chose (`picks`).
	 */
	public static function groupHomeByProducer(Distribution $eDistribution): void {

		$eDistribution->expects(['id', 'cPointHome']);

		$cPointAddress = \shop\Point::model()
			->select(['id', 'address', 'place'])
			->whereId('IN', $eDistribution['cPointHome']->getIds())
			->getCollection(NULL, NULL, 'id');

		$producersSeen = [];

		$eDistribution['picks'] = FALSE;

		foreach($eDistribution['cPointHome'] as $ePoint) {

			$ePoint['address'] = $cPointAddress[$ePoint['id']]['address'];
			$ePoint['place'] = $cPointAddress[$ePoint['id']]['place'];

			$cProducer = new \Collection();
			$contracts = [];

			$producer = function(Subscription $eSubscription) use ($cProducer, &$contracts): Producer {

				$eProducer = $eSubscription['contract']['producer'];

				if($cProducer->offsetExists($eProducer['id']) === FALSE) {
					$cProducer[$eProducer['id']] = new Producer([
						'id' => $eProducer['id'],
						'producer' => $eProducer['producer'],
						'cSubscriptionDistribution' => new \Collection(),
						'cSubscriptionOrder' => new \Collection(),
						'picks' => FALSE
					]);
				}

				$contracts[$eProducer['id']][$eSubscription['contract']['id']] = TRUE;

				return $cProducer[$eProducer['id']];

			};

			foreach($ePoint['cSubscriptionDistribution'] as $eSubscriptionDistribution) {

				$eSubscription = $eSubscriptionDistribution['subscription'];

				// La règle de la carte (`HomeUi::getDistributionRows()`) : une ligne retirée du contrat, une
				// absence et un panier reporté ne se retirent pas ce jour-là, et une commande par date
				// apporte ce qu'elle a commandé.
				if($eSubscriptionDistribution['withdrawn']) {
					$eSubscriptionDistribution['served'] = FALSE;
				} else {
					$eSubscriptionDistribution['served'] = match($eSubscription['contract']['profile']) {
						Contract::ORDER_BY_DATE => $eSubscriptionDistribution['cSubscriptionDistributionProduct']->notEmpty(),
						Contract::SEASON_BASKET => (
							$eSubscriptionDistribution['status'] !== SubscriptionDistribution::ABSENT and
							$eSubscriptionDistribution['postponedTo']->empty()
						)
					};
				}

				$eProducer = $producer($eSubscription);
				$eProducer['cSubscriptionDistribution'][] = $eSubscriptionDistribution;

				if($eSubscriptionDistribution['served']) {
					$eProducer['picks'] = TRUE;
				}

			}

			foreach($ePoint['cSubscriptionOrder'] as $eSubscription) {

				$eProducer = $producer($eSubscription);
				$eProducer['cSubscriptionOrder'][] = $eSubscription;
				$eProducer['picks'] = TRUE;

			}

			foreach($cProducer as $eProducer) {

				$eProducer['severalContracts'] = (count($contracts[$eProducer['id']]) > 1);

				$producersSeen[] = $eProducer['id'];

				if($eProducer['picks']) {
					$eDistribution['picks'] = TRUE;
				}

			}

			// Le tri de PHP est stable : chaque groupe garde l'ordre de la carte.
			$cProducer->sort(fn(Producer $eProducerFirst, Producer $eProducerSecond) => ($eProducerSecond['picks'] <=> $eProducerFirst['picks']));

			$ePoint['cProducerHome'] = $cProducer;

		}

		$eDistribution['cProducerOther'] = Producer::model()
			->select(['id', 'producer' => ['name']])
			->join(DistributionHolder::model(), 'm1.id = m2.producer AND m2.status = '.DistributionHolder::model()->format(DistributionHolder::ACTIVE))
			->where('m2.distribution', $eDistribution)
			->getCollection(NULL, NULL, 'id')
			->find(fn(Producer $eProducer) => in_array($eProducer['id'], $producersSeen, TRUE) === FALSE)
			->sort(['producer' => ['name']], natural: TRUE);

	}

	/**
	 * Le passage du matin : ce qui reste à régler, puis le rappel de permanence, qui saute les
	 * personnes que l'e-mail des règlements vient de prévenir de leur permanence (H13).
	 *
	 * Le rappel de permanence part même quand la passe des règlements lève, avec les personnes prévenues
	 * jusque-là : il ne dépendait d'aucun autre envoi avant elle, et une erreur sur une seule AMAP en
	 * priverait sinon tout le parc ce matin-là, une permanence du jour même étant perdue. L'exception
	 * repart ensuite, pour que le passage reste en échec.
	 *
	 * Les deux passes arrivent en argument, le cron y passe `remindPayment()` et `DutyLib::remind()` :
	 * c'est ce qui permet à un test d'éprouver, sur sa seule AMAP, un passage où la première lève.
	 */
	public static function remindMorning(\Closure $payment, \Closure $duties): void {

		$mentioned = [];

		try {
			$payment($mentioned);
		} finally {
			$duties($mentioned);
		}

	}

	/**
	 * La passe de ce qui reste à régler, sur chaque AMAP qui l'a réglée. Elle pose dans `$mentioned`,
	 * par poste de permanence, les clients que ses e-mails ont prévenus de leur permanence, au fil des
	 * envois : une passe interrompue laisse ainsi au rappel de permanence ceux qu'elle a déjà prévenus
	 * (`remindMorning()`).
	 *
	 * @param array<int, list<int>> $mentioned par identifiant de poste, les identifiants de client
	 * @return int le nombre d'e-mails partis
	 */
	public static function remindPayment(array &$mentioned): int {

		$cConfiguration = Configuration::model()
			->select(['amap' => \structure\StructureElement::getSelection(), 'features', 'dutyRemindDays', 'remindPaymentDays', 'membershipMethods', 'membershipCheckOrder', 'membershipIban', 'membershipTransferLabel'])
			->whereRemindPaymentDays('!=', NULL)
			->getCollection()
			->find(fn(Configuration $eConfiguration) => $eConfiguration->hasFeature('remind'));

		$sent = 0;

		foreach($cConfiguration as $eConfiguration) {
			$sent += self::remindPaymentByAmap($eConfiguration, $mentioned);
		}

		return $sent;

	}

	/**
	 * La passe des règlements pour une AMAP : chaque distribution de la fenêtre se réserve, puis chaque
	 * personne qui y a un règlement attendu reçoit son e-mail.
	 *
	 * Les postes que le rappel de permanence enverrait dans ce passage se lisent une fois, avant les
	 * distributions : c'est la même lecture que celle du rappel (`DutyLib::getRemindable()`), donc
	 * l'e-mail des règlements ne parle que d'une permanence que ce rappel aurait annoncée ce matin.
	 *
	 * Une personne entre dans `$mentioned` juste après son envoi, comme dans `remindPayment()`.
	 *
	 * @param array<int, list<int>> $mentioned par identifiant de poste, les identifiants de client
	 * @return int le nombre d'e-mails partis
	 */
	public static function remindPaymentByAmap(Configuration $eConfiguration, array &$mentioned = []): int {

		$eStructureAmap = $eConfiguration['amap'];

		$cDuty = ($eConfiguration->hasFeature('duties') and $eConfiguration['dutyRemindDays'] !== NULL) ?
			DutyLib::getRemindable($eConfiguration) :
			new \Collection();

		$sent = 0;

		$eCustomize = \mail\CustomizeLib::getByType($eStructureAmap, Configuration::CUSTOMIZE_REMIND_PAYMENT);

		foreach(self::getPaymentDue($eConfiguration) as $eDistribution) {

			// Avant la réservation : une date réservée sans sa vente ne repart plus, et l'e-mail ne dirait jamais la somme.
			if(self::hasSalePending($eDistribution)) {
				continue;
			}

			if(DistributionLib::reservePaymentEmail($eDistribution) === FALSE) {
				continue;
			}

			foreach(self::getPaymentRecipients($eConfiguration, $eDistribution, $cDuty) as $recipient) {

				$eCustomer = $recipient['customer'];

				// Une copie par destinataire : rien de ce qui est posé pour l'un ne reste pour le suivant.
				$eDistributionMail = clone $eDistribution;
				$eDistributionMail['eConfiguration'] = $eConfiguration;
				$eDistributionMail['recipient'] = $recipient;

				new \mail\SendLib()
					->setStructure($eStructureAmap)
					->setCustomer($eCustomer)
					->setFromName($eStructureAmap['name'])
					->setTo($eCustomer['email'])
					->setReplyTo($eStructureAmap['legalEmail'])
					->setContent(...MailUi::getPaymentRemindMail($eDistributionMail, $eCustomize))
					->send();

				foreach($recipient['cDuty'] as $eDuty) {
					$mentioned[$eDuty['id']][] = $eCustomer['id'];
				}

				$sent++;

			}

		}

		return $sent;

	}

	/**
	 * La relance de ce qui reste impayé après une distribution, sur chaque AMAP qui a réglé le rappel
	 * des règlements : celui qui n'a pas réglé à la date en est prévenu une fois, une semaine après.
	 * La relance n'a pas de réglage à elle, le rappel d'avant la date la porte : son extinction par
	 * contrat, et celle de toute la rubrique, valent pour les deux.
	 *
	 * @return int le nombre d'e-mails partis
	 */
	public static function remindUnpaid(): int {

		$cConfiguration = Configuration::model()
			->select(['amap' => \structure\StructureElement::getSelection(), 'features'])
			->whereRemindPaymentDays('!=', NULL)
			->getCollection()
			->find(fn(Configuration $eConfiguration) => $eConfiguration->hasFeature('remind'));

		$sent = 0;

		foreach($cConfiguration as $eConfiguration) {
			$sent += self::remindUnpaidByAmap($eConfiguration);
		}

		return $sent;

	}

	/**
	 * Chaque distribution se réserve avant ses envois, comme dans `remindPaymentByAmap()`, et ses
	 * factures et ses échéances ne sont donc relancées qu'une fois. Une vente se réserve aussi, une par
	 * une avant l'envoi (`RemindUnpaidLib::reserve()`), et ne repart jamais.
	 *
	 * @return int le nombre d'e-mails partis
	 */
	public static function remindUnpaidByAmap(Configuration $eConfiguration): int {

		$eStructureAmap = $eConfiguration['amap'];

		$sent = 0;

		$eCustomize = \mail\CustomizeLib::getByType($eStructureAmap, Configuration::CUSTOMIZE_REMIND_UNPAID);

		foreach(self::getUnpaidDue($eConfiguration) as $eDistribution) {

			// Une distribution que la relance d'une autre passe vient de réserver ne rappelle plus que ses ventes.
			$salesOnly = (
				$eDistribution['inWindow'] === FALSE or
				DistributionLib::reserveUnpaidEmail($eDistribution) === FALSE
			);

			foreach(self::getUnpaidRecipients($eStructureAmap, $eDistribution, $salesOnly) as $recipient) {

				// Une facture est gardée par la réservation de sa distribution, une vente par la sienne :
				// celle qu'une autre passe vient de réserver sort de l'e-mail.
				$payers = [];

				foreach($recipient['payers'] as $payer) {

					if(
						$payer['payer'] instanceof \selling\Invoice or
						RemindUnpaidLib::reserve($payer['payer'])
					) {
						$payers[] = $payer;
					}

				}

				$recipient['payers'] = $payers;

				if(
					$recipient['payers'] === [] and
					$recipient['payments'] === []
				) {
					continue;
				}

				$eCustomer = $recipient['customer'];

				// Une copie par destinataire : rien de ce qui est posé pour l'un ne reste pour le suivant.
				$eDistributionMail = clone $eDistribution;
				$eDistributionMail['eConfiguration'] = $eConfiguration;
				$eDistributionMail['recipient'] = $recipient;

				new \mail\SendLib()
					->setStructure($eStructureAmap)
					->setCustomer($eCustomer)
					->setFromName($eStructureAmap['name'])
					->setTo($eCustomer['email'])
					->setReplyTo($eStructureAmap['legalEmail'])
					->setContent(...MailUi::getUnpaidRemindMail($eDistributionMail, $eCustomize))
					->send();

				$sent++;

			}

		}

		return $sent;

	}

	/** Les bornes de la relance des impayés, le jour d'il y a trente jours et celui d'il y a sept (`UNPAID_DAYS`). */
	private static function getUnpaidWindow(): array {

		[$daysMin, $daysMax] = self::UNPAID_DAYS;

		return [
			date('Y-m-d', \Clock::shift('-'.$daysMax.' days')),
			date('Y-m-d', \Clock::shift('-'.$daysMin.' days'))
		];

	}

	/**
	 * Les distributions passées depuis 7 à 30 jours (`UNPAID_DAYS`) : une semaine laisse au producteur
	 * le temps de noter ce qu'il a reçu, et une passe manquée se rattrape pendant trois semaines. Au
	 * delà, ce qui reste dû se lit dans le bilan de la saison.
	 *
	 * S'y ajoutent, hors de cette fenêtre (`inWindow` faux), les distributions dont une vente n'a été
	 * livrée qu'au rattrapage, après la relance de la distribution ou après ses trente jours : elle part
	 * à la passe qui suit sa livraison, si sa date a passé sept jours et que la livraison date de moins
	 * de trente (`RemindUnpaidLib::getUnpaidLateShopDates()`).
	 */
	public static function getUnpaidDue(Configuration $eConfiguration): \Collection {

		$eStructureAmap = $eConfiguration['amap'];

		[$dateStart, $dateEnd] = self::getUnpaidWindow();

		$cProducerAmap = Producer::model()
			->select('id')
			->whereAmap($eStructureAmap)
			->getCollection();

		$cDistribution = DistributionLib::getUnpaidDue(
			$eStructureAmap,
			$dateStart,
			$dateEnd,
			RemindUnpaidLib::getUnpaidLateShopDates(
				Subscription::model()
					->select('id')
					->whereId('IN', self::getRemindedSql($cProducerAmap))
					->getCollection(),
				$dateStart,
				$dateEnd
			)
		);

		DistributionLib::fillWithYear($cDistribution);

		return $cDistribution;

	}

	/**
	 * Les titulaires à relancer pour cette distribution passée, chacun avec ce qu'il doit encore :
	 * - `payers`, la vente livrée ce jour-là d'un contrat réglé à la distribution
	 *   (`SaleLib::getUnpaidBySubscriptions()`), ou d'un contrat sur facture la facture émise depuis
	 *   la distribution précédente (`deliveryDateBefore`) jusqu'à celle-ci
	 *   (`SaleLib::getUnpaidByInvoiceDate()`), tant que rien n'y est encaissé, une fois par pièce ;
	 * - `payments`, sous l'échéancier, les échéances échues depuis la distribution précédente
	 *   (`deliveryDateBefore`) jusqu'à celle-ci, que le producteur n'a pas notées réglées.
	 *
	 * Chaque dette appartient ainsi à une seule distribution, réservée une fois : elle n'est rappelée
	 * qu'une fois. Une facture se rattache à sa date et non aux livraisons qu'elle porte : émise
	 * après la distribution, elle n'existe pas encore quand la relance de celle-ci part, et c'est la
	 * suivante de l'AMAP qui la rappelle, que la souscription y soit servie ou non. Les échéances et
	 * les factures se lisent donc sur toute l'AMAP, les ventes du jour sur les seuls paniers de la
	 * distribution.
	 *
	 * Une souscription en brouillon ne doit rien, une souscription annulée doit encore ce qu'elle a
	 * reçu. Le rappel éteint sur un contrat (`remindPayment`) l'éteint ici aussi, et une fiche sans
	 * adresse ou qui a quitté l'AMAP ne reçoit rien.
	 *
	 * Une vente déjà rappelée (`RemindUnpaid`) ne revient pas. `$salesOnly` ne garde que les ventes
	 * livrées depuis moins de trente jours, pour une distribution dont les factures et les échéances
	 * sont déjà parties ou ont passé leurs trente jours (`DistributionLib::getUnpaidDue()`, `inWindow`).
	 *
	 * @return array<int, array{customer: \selling\Customer, payers: list<array>, payments: list<SubscriptionPayment>, links: list<array>}> par identifiant de client
	 */
	public static function getUnpaidRecipients(\structure\Structure $eStructureAmap, Distribution $eDistribution, bool $salesOnly = FALSE): array {

		$eDistribution->expects(['shopDate' => ['deliveryDate'], 'deliveryDateBefore']);

		$propertiesSubscription = [
			'status', 'paymentMode', 'invoicing', 'remindPayment',
			'contract' => ['name', 'paymentMode', 'invoicing', 'producer' => ['producer' => ['name']]],
			'customer' => ['firstName', 'lastName', 'name', 'email', 'status']
		];

		$cProducer = DistributionHolder::model()
			->select(['producer'])
			->whereDistribution($eDistribution)
			->whereStatus(DistributionHolder::ACTIVE)
			->getColumn('producer');

		$cSubscription = new \Collection();

		foreach(SubscriptionDistributionLib::getSheetByProducersAndDistribution($cProducer, $eDistribution, $propertiesSubscription) as $eSubscriptionDistribution) {
			$eSubscription = $eSubscriptionDistribution['subscription'];
			$cSubscription[$eSubscription['id']] = $eSubscription;
		}

		$cSubscription = $cSubscription->find(fn(Subscription $eSubscription) => (
			$eSubscription['status'] !== Subscription::DRAFT and
			$eSubscription['remindPayment']
		));

		$cProducerAmap = Producer::model()
			->select('id')
			->whereAmap($eStructureAmap)
			->getCollection();

		if($salesOnly) {
			$cSubscriptionPayment = new \Collection();
		} else {
			$cSubscriptionPayment = SubscriptionPayment::model()
				->select(['id', 'dueAt', 'amount', 'subscription' => $propertiesSubscription])
				->whereSubscription('IN', self::getRemindedSql($cProducerAmap))
				->whereDueAt('>', $eDistribution['deliveryDateBefore'], if: $eDistribution['deliveryDateBefore'] !== NULL)
				->whereDueAt('<=', $eDistribution['shopDate']['deliveryDate'])
				->wherePaidAt(NULL)
				->whereAmount('>', 0)
				->sort(['dueAt' => SORT_ASC, 'id' => SORT_ASC])
				->getCollection()
				->find(fn(SubscriptionPayment $eSubscriptionPayment) => Contract::isScheduleMode(SubscriptionLib::getPaymentMode($eSubscriptionPayment['subscription'])[0]));
		}

		$recipients = [];

		$addRecipient = function(Subscription $eSubscription) use(&$recipients) {

			$eCustomer = $eSubscription['customer'];

			$recipients[$eCustomer['id']] ??= ['customer' => $eCustomer, 'payers' => [], 'payments' => [], 'links' => []];
			$recipients[$eCustomer['id']]['links'][$eSubscription['id']] = [
				'subscription' => $eSubscription,
				'unsubscribeKey' => self::getUnsubscribeKey($eSubscription, $eCustomer, 'remindPayment')
			];

			return $eCustomer['id'];

		};

		$cSubscriptionSale = $cSubscription->find(fn(Subscription $eSubscription) => SubscriptionLib::getPaymentMode($eSubscription)[0] === Contract::SALE);

		$unpaid = SaleLib::getUnpaidBySubscriptions($cSubscriptionSale, new \Collection([$eDistribution['shopDate']]));

		if($unpaid !== []) {

			[$deliveredSince] = self::getUnpaidWindow();

			// Sans ses factures ni ses échéances, une distribution ne porte que les ventes livrées depuis moins de trente jours, comme celle qui a fait relire sa date
			$salesDue = \selling\Sale::model()
				->whereId('IN', array_map(fn(array $line) => $line['payer']['id'], $unpaid))
				->whereStatusAt('>=', $deliveredSince, if: $salesOnly)
				->where('NOT '.new RemindUnpaidModel()->whereSale(new \Sql('m1.id'))->existsSql())
				->getColumn('id');

			$unpaid = array_filter($unpaid, fn(array $line) => in_array($line['payer']['id'], $salesDue, TRUE));

		}

		if($salesOnly === FALSE) {
			$unpaid += SaleLib::getUnpaidByInvoiceDate(self::getRemindedSql($cProducerAmap), $propertiesSubscription, $eDistribution['deliveryDateBefore'], $eDistribution['shopDate']['deliveryDate']);
		}

		foreach($unpaid as $payer => $line) {

			foreach($line['cSubscription'] as $eSubscription) {

				$customer = $addRecipient($eSubscription);

				$recipients[$customer]['payers'][$payer] ??= ['payer' => $line['payer'], 'cSubscription' => new \Collection()];
				$recipients[$customer]['payers'][$payer]['cSubscription'][$eSubscription['id']] = $eSubscription;

			}

		}

		foreach($cSubscriptionPayment as $eSubscriptionPayment) {

			$customer = $addRecipient($eSubscriptionPayment['subscription']);
			$recipients[$customer]['payments'][] = $eSubscriptionPayment;

		}

		$recipientsReachable = [];

		foreach($recipients as $customer => $recipient) {

			$eCustomer = $recipient['customer'];

			if(
				$eCustomer['email'] === NULL or
				$eCustomer['status'] !== \selling\Customer::ACTIVE
			) {
				continue;
			}

			$recipient['payers'] = array_values($recipient['payers']);
			$recipient['links'] = array_values($recipient['links']);

			$recipientsReachable[$customer] = $recipient;

		}

		return $recipientsReachable;

	}

	/**
	 * Les souscriptions de ces producteurs que la relance des impayés rappelle, en sous-requête :
	 * toutes saisons, hors brouillon, qui ne doit rien, et hors rappel éteint (`remindPayment`).
	 * Les échéances et les factures se bornent ensuite par leur date, qui seule tient le volume.
	 */
	private static function getRemindedSql(\Collection $cProducer): \Sql {

		return new SubscriptionModel()
			->select('id')
			->whereContract('IN', new ContractModel()
				->select('id')
				->whereProducer('IN', $cProducer)
				->getSql('t'))
			->whereStatus('!=', Subscription::DRAFT)
			->whereRemindPayment(TRUE)
			->getSql();

	}

	/** La cotisation due se vire-t-elle : annoncée par un moyen par lequel l'AMAP la reçoit en virement. */
	public static function isMembershipTransfer(Configuration $eConfiguration, Membership $eMembership): bool {

		return (
			$eMembership->notEmpty() and
			$eMembership['method']->notEmpty() and
			$eConfiguration->acceptsMembershipTransferBy($eMembership['method'])
		);

	}

	/**
	 * Les distributions dont les règlements sont à annoncer : actives, entre aujourd'hui et le délai du
	 * réglage, et pas encore annoncées. Une fenêtre et non le seul jour du délai : une passe manquée se
	 * rattrape à la suivante, tant que la distribution n'est pas passée.
	 */
	public static function getPaymentDue(Configuration $eConfiguration): \Collection {

		$cDistribution = DistributionLib::getByAmapUntil($eConfiguration['amap'], DutyLib::getWindowEnd($eConfiguration['remindPaymentDays']))
			->find(fn(Distribution $eDistribution) => $eDistribution['paymentEmailedAt'] === NULL);

		$today = new \DateTimeImmutable(\Clock::date());

		// `daysBefore` dit au titre « aujourd'hui » ou « demain » : une passe rattrapée n'annonce pas
		// « demain » une distribution qui tombe le jour même.
		foreach($cDistribution as $eDistribution) {
			$eDistribution['daysBefore'] = $today->diff(new \DateTimeImmutable($eDistribution['shopDate']['deliveryDate']))->days;
		}

		DistributionLib::fillPoints($cDistribution);
		DistributionLib::fillWithYear($cDistribution);

		return $cDistribution;

	}

	/**
	 * Les souscriptions signées servies à cette date, dont le rappel n'a pas été éteint, par
	 * identifiant. Un producteur qui ne livre pas ce jour-là n'y attend aucun règlement.
	 */
	private static function getPaymentSubscriptions(Distribution $eDistribution): \Collection {

		$cProducer = DistributionHolder::model()
			->select(['producer'])
			->whereDistribution($eDistribution)
			->whereStatus(DistributionHolder::ACTIVE)
			->getColumn('producer');

		$cSubscriptionDistribution = SubscriptionDistributionLib::getSheetByProducersAndDistribution($cProducer, $eDistribution, [
			'status', 'paymentMode', 'invoicing', 'signedAt', 'remindPayment', 'customerProducer',
			'contract' => ['name', 'paymentMode', 'invoicing', 'producer' => ['producer' => ['name']]],
			'product' => ['name'],
			'customer' => ['firstName', 'lastName', 'name', 'email', 'status']
		]);

		$cSubscription = new \Collection();

		foreach($cSubscriptionDistribution as $eSubscriptionDistribution) {

			$eSubscription = $eSubscriptionDistribution['subscription'];

			if(
				$eSubscription['status'] === Subscription::SIGNED and
				$eSubscription['remindPayment']
			) {
				$cSubscription[$eSubscription['id']] = $eSubscription;
			}

		}

		$cSubscription->sort(['id' => SORT_ASC]);

		return $cSubscription;

	}

	/**
	 * La vente du jour d'un contrat réglé à la distribution n'est pas encore née, et elle le sera : la
	 * naissance de sa vente (`SaleLib::getDueAt()`) est à venir, ou passée depuis moins de
	 * `SALE_TASK_HOURS`. Annoncer la date maintenant la réserverait sans la somme, et l'e-mail ne
	 * repartirait plus, quand le délai du réglage dépasse l'avance de naissance des ventes.
	 *
	 * Seuls les producteurs de ces souscriptions retiennent la date, sur le terme que `getSaleTerms()`
	 * leur donne : une vente déjà créée n'attend rien, et un producteur ne retarde pas le rappel d'un autre.
	 * Le jour de la livraison, la date n'attend plus : la fenêtre des règlements ne la reprendrait pas
	 * le lendemain (`DistributionLib::getByAmapUntil()`) et le rappel ne partirait jamais.
	 */
	private static function hasSalePending(Distribution $eDistribution): bool {

		if($eDistribution['daysBefore'] === 0) {
			return FALSE;
		}

		$cSubscriptionSale = self::getPaymentSubscriptions($eDistribution)
			->find(fn(Subscription $eSubscription) => SubscriptionLib::getPaymentMode($eSubscription)[0] === Contract::SALE);

		if($cSubscriptionSale->empty()) {
			return FALSE;
		}

		$bornIds = \selling\Item::model()
			->select(['subscription'])
			->whereSubscription('IN', $cSubscriptionSale)
			->whereShopDate($eDistribution['shopDate'])
			->whereIngredientOf(NULL)
			->getColumn('subscription')
			->getIds();

		$producerIds = [];

		foreach($cSubscriptionSale as $eSubscription) {

			if(in_array($eSubscription['id'], $bornIds, TRUE) === FALSE) {
				$producerIds[] = $eSubscription['contract']['producer']['id'];
			}

		}

		if($producerIds === []) {
			return FALSE;
		}

		$cProducer = DistributionHolder::model()
			->select(['producer' => Producer::getSelection()])
			->whereDistribution($eDistribution)
			->whereStatus(DistributionHolder::ACTIVE)
			->getColumn('producer');

		$cDistribution = new \Collection();
		$cDistribution[$eDistribution['id']] = $eDistribution;

		$terms = SubscriptionDistributionLib::getSaleTerms($cProducer, $cDistribution)[$eDistribution['id']] ?? [];

		$bornAfter = date('Y-m-d H:i:s', \Clock::shift('-'.self::SALE_TASK_HOURS.' hours'));

		foreach(array_unique($producerIds) as $producerId) {

			// `getSaleTerms()` ne donne de terme qu'aux producteurs qui ont une ligne engagée sur la date : une souscription servie sans ligne n'en a pas.
			if(isset($terms[$producerId]) and SaleLib::getDueAt($eDistribution['shopDate'], $terms[$producerId]) > $bornAfter) {
				return TRUE;
			}

		}

		return FALSE;

	}

	/**
	 * Les personnes à qui écrire pour cette distribution, chacune avec ce qu'on attend d'elle ce
	 * jour-là. Seules les souscriptions signées servies ce jour, report compris, dont le rappel n'a
	 * pas été éteint, comptent :
	 * - `wallets`, la cagnotte d'une souscription réglée par la cagnotte, quand son solde ne couvre pas
	 *   les distributions jusqu'à celle-ci comprise (`WalletLib::getByCustomersAt()`), une fois par
	 *   cagnotte : elle réunit les contrats d'un même producteur. Elle porte `refill` quand la fiche,
	 *   reliée à un compte, se recharge en ligne, la porte de `/payment/wallet:refill` ;
	 * - `sales`, la vente du jour d'un contrat réglé à la distribution, qui reste due
	 *   (`SaleLib::getDueBySubscriptions()`), une fois par vente : elle réunit elle aussi les contrats
	 *   d'un même producteur.
	 *
	 * Une personne qui n'a ni l'un ni l'autre ne reçoit rien. Celle qui en a un porte aussi sa
	 * cotisation encore due (`eMembership`) et si elle se vire (`membershipTransfer`), ses postes de
	 * cette date que le rappel de permanence enverrait ce matin (`cDuty`, H13), et un lien par
	 * souscription citée pour éteindre le rappel (`links`).
	 *
	 * Le titulaire seul reçoit l'e-mail : une cagnotte partagée n'a qu'un payeur, le titulaire, à qui
	 * appartient la fiche.
	 *
	 * @return array<int, array{customer: \selling\Customer, wallets: list<\selling\Customer>, sales: list<array>, eMembership: Membership, membershipTransfer: bool, cDuty: \Collection, links: list<array>}> par identifiant de client
	 */
	public static function getPaymentRecipients(Configuration $eConfiguration, Distribution $eDistribution, \Collection $cDuty): array {

		$cSubscription = self::getPaymentSubscriptions($eDistribution);

		$cSubscriptionWallet = $cSubscription->find(fn(Subscription $eSubscription) => SubscriptionLib::getPaymentMode($eSubscription)[0] === Contract::WALLET);
		$customerIds = array_values(array_unique($cSubscriptionWallet->makeArray(fn(Subscription $eSubscription) => $eSubscription['customerProducer']['id'])));

		$cCustomerWallet = WalletLib::getByCustomersAt($customerIds, $eDistribution['shopDate']['deliveryDate']);

		foreach($cCustomerWallet as $eCustomerWallet) {
			$eCustomerWallet['refill'] = (
				$eCustomerWallet['user']->notEmpty() and
				$eCustomerWallet->acceptPublicWalletOnline()
			);
		}

		$sales = SaleLib::getDueBySubscriptions($cSubscription, $eDistribution['shopDate']);

		$recipients = [];

		$addRecipient = function(Subscription $eSubscription) use(&$recipients) {

			$eCustomer = $eSubscription['customer'];

			$recipients[$eCustomer['id']] ??= ['customer' => $eCustomer, 'wallets' => [], 'sales' => [], 'links' => []];
			$recipients[$eCustomer['id']]['links'][$eSubscription['id']] = [
				'subscription' => $eSubscription,
				'unsubscribeKey' => self::getUnsubscribeKey($eSubscription, $eCustomer, 'remindPayment')
			];

			return $eCustomer['id'];

		};

		foreach($cSubscriptionWallet as $eSubscription) {

			$eCustomerWallet = $cCustomerWallet[$eSubscription['customerProducer']['id']];

			if($eCustomerWallet['missingAt'] <= 0.0) {
				continue;
			}

			$customer = $addRecipient($eSubscription);
			$recipients[$customer]['wallets'][$eCustomerWallet['id']] = $eCustomerWallet;

		}

		foreach($cSubscription as $eSubscription) {

			if(isset($sales[$eSubscription['id']]) === FALSE) {
				continue;
			}

			$eSale = $sales[$eSubscription['id']];
			$customer = $addRecipient($eSubscription);

			$recipients[$customer]['sales'][$eSale['id']] ??= ['sale' => $eSale, 'cSubscription' => new \Collection()];
			$recipients[$customer]['sales'][$eSale['id']]['cSubscription'][$eSubscription['id']] = $eSubscription;

		}

		$recipientsReachable = [];

		foreach($recipients as $customer => $recipient) {

			$eCustomer = $recipient['customer'];

			if(
				$eCustomer['email'] === NULL or
				$eCustomer['status'] !== \selling\Customer::ACTIVE
			) {
				continue;
			}

			$recipient['wallets'] = array_values($recipient['wallets']);
			$recipient['sales'] = array_values($recipient['sales']);
			$recipient['links'] = array_values($recipient['links']);
			$recipient['eMembership'] = MembershipLib::getDueByCustomer($eConfiguration['amap'], $eCustomer);
			$recipient['membershipTransfer'] = self::isMembershipTransfer($eConfiguration, $recipient['eMembership']);
			$recipient['cDuty'] = $cDuty->find(fn(Duty $eDuty) => (
				$eDuty['distribution']->is($eDistribution) and
				$eDuty['cVolunteer']->find(fn(Volunteer $eVolunteer) => $eVolunteer['customer']['id'] === $customer)->notEmpty()
			));

			$recipientsReachable[$customer] = $recipient;

		}

		return $recipientsReachable;

	}

	/**
	 * La clé du lien de pied qui éteint un rappel sur une souscription. Signée et non chiffrée : elle
	 * ne cache rien, elle prouve que le lien vient de l'e-mail. Elle nomme la personne à qui il est
	 * parti, que la page de désinscription confronte à la souscription.
	 */
	public static function getUnsubscribeKey(Subscription $eSubscription, \selling\Customer $eCustomer, string $property): string {

		return \main\CryptLib::sign('amapRemind:'.$eSubscription['id'].':'.$eCustomer['id'].':'.$property, 'mail');

	}

	/**
	 * La souscription et le rappel qu'une clé désigne, ou une souscription vide quand la clé est
	 * fausse, que la personne n'est plus ni titulaire ni second adhérent, ou que la souscription
	 * n'est pas de cette AMAP. Le rappel est posé en `remindProperty`.
	 */
	public static function getByUnsubscribeKey(\structure\Structure $eStructureAmap, string $key): Subscription {

		$data = \main\CryptLib::verify($key, 'mail');

		if($data === NULL or preg_match('/^amapRemind:([0-9]+):([0-9]+):(remindPayment)$/', $data, $match) === 0) {
			return new Subscription();
		}

		[, $subscriptionId, $customerId, $property] = $match;

		// Bornée à la souscription que la clé signée désigne.
		$eSubscription = self::getRemindable($eStructureAmap, (int)$subscriptionId);

		if($eSubscription->empty()) {
			return new Subscription();
		}

		$customers = [$eSubscription['customer']['id']];

		if($eSubscription['customerSecond']->notEmpty()) {
			$customers[] = $eSubscription['customerSecond']['id'];
		}

		if(in_array((int)$customerId, $customers, TRUE) === FALSE) {
			return new Subscription();
		}

		$eSubscription['remindProperty'] = $property;

		return $eSubscription;

	}

	/**
	 * La souscription dont l'adhérent règle le rappel de ce qui reste à régler depuis son espace, ou une
	 * souscription vide quand elle n'est pas de cette AMAP, que la fiche n'en est ni le titulaire ni le
	 * second adhérent, ou qu'elle n'est qu'un brouillon, qui ne l'engage à rien et dont aucun rappel ne
	 * part. Même lecture et même rappel posé en `remindProperty` que `getByUnsubscribeKey()`, la fiche
	 * du compte connecté tenant lieu de clé.
	 */
	public static function getForCustomer(\structure\Structure $eStructureAmap, \selling\Customer $eCustomer, int $subscriptionId): Subscription {

		$eCustomer->expects(['id']);

		$eSubscription = self::getRemindable($eStructureAmap, $subscriptionId, ['status']);

		if(
			$eSubscription->empty() or
			$eSubscription->isEngaged() === FALSE or
			(
				$eSubscription['customer']->is($eCustomer) === FALSE and
				$eSubscription['customerSecond']->is($eCustomer) === FALSE
			)
		) {
			return new Subscription();
		}

		$eSubscription['remindProperty'] = 'remindPayment';

		return $eSubscription;

	}

	/**
	 * La souscription dont un rappel se règle, avec ses deux adhérents et ce que la page de réglage nomme, ou une
	 * souscription vide quand elle n'est pas de cette AMAP. Lue sans connexion, avant qu'aucune structure ne soit
	 * ouverte : la souscription vit dans la base commune. Chaque appelant juge ensuite la personne qui règle.
	 */
	private static function getRemindable(\structure\Structure $eStructureAmap, int $subscriptionId, array $properties = []): Subscription {

		$eSubscription = Subscription::model()
			->select(array_merge([
				'id', 'customer', 'customerSecond', 'remindPayment',
				'contract' => ['name', 'producer' => ['amap']],
				'product' => ['name']
			], $properties))
			->whereId($subscriptionId)
			->get();

		if(
			$eSubscription->empty() or
			$eSubscription['contract']['producer']['amap']->is($eStructureAmap) === FALSE
		) {
			return new Subscription();
		}

		return $eSubscription;

	}

	/**
	 * Le rappel éteint sur cette souscription seule, pour ses deux adhérents : le réglage est celui
	 * de la souscription (H2).
	 */
	public static function unsubscribe(Subscription $eSubscription): void {
		self::updateRemind($eSubscription, FALSE);
	}

	/** Le rappel rallumé, par la même page et sur la même souscription. */
	public static function resubscribe(Subscription $eSubscription): void {
		self::updateRemind($eSubscription, TRUE);
	}

	private static function updateRemind(Subscription $eSubscription, bool $remind): void {

		$eSubscription->expects(['remindProperty']);

		$eSubscription[$eSubscription['remindProperty']] = $remind;

		SubscriptionLib::update($eSubscription, [$eSubscription['remindProperty']]);

	}

	/**
	 * Les e-mails de la page Rappels aux adhérents que la structure personnalise, déclarés au registre
	 * de `base/mail` par `amap/lib/Mail.o.php`.
	 */
	public static function getCustomizeTypes(): array {

		// Rappels éteints, leurs e-mails ne partent pas et ne se personnalisent pas, comme celui de la
		// permanence sans permanences.
		$accept = fn(\structure\Structure $eStructure): bool => (
			$eStructure->conf(Configuration::class)->notEmpty() and
			$eStructure->conf(Configuration::class)->hasFeature('remind')
		);

		return [
			Configuration::CUSTOMIZE_REMIND_DISTRIBUTION => [
				'variables' => ['customer', 'structure', 'date'],
				'blocks' => ['content', 'link'],
				'accept' => $accept,
				'example' => fn(\structure\Structure $eStructure): Distribution => self::getDistributionExample(self::getExampleConfiguration($eStructure->conf(Configuration::class), $eStructure)),
				'ui' => MailUi::class
			],
			Configuration::CUSTOMIZE_REMIND_PAYMENT => [
				'variables' => ['customer', 'structure', 'date'],
				'blocks' => ['payments', 'link'],
				'accept' => $accept,
				'example' => fn(\structure\Structure $eStructure): Distribution => self::getPaymentExample(self::getExampleConfiguration($eStructure->conf(Configuration::class), $eStructure)),
				'ui' => MailUi::class
			],
			Configuration::CUSTOMIZE_REMIND_UNPAID => [
				'variables' => ['customer', 'structure', 'date'],
				'blocks' => ['payments', 'link'],
				'accept' => $accept,
				'example' => fn(\structure\Structure $eStructure): Distribution => self::getUnpaidExample(self::getExampleConfiguration($eStructure->conf(Configuration::class), $eStructure)),
				'ui' => MailUi::class
			],
			Configuration::CUSTOMIZE_REMIND_DUTY => [
				'variables' => ['customer', 'structure', 'date', 'duty'],
				'blocks' => ['facts', 'link'],
				'accept' => fn(\structure\Structure $eStructure): bool => (
					$eStructure->conf(Configuration::class)->notEmpty() and
					$eStructure->conf(Configuration::class)->hasFeature('duties')
				),
				'example' => fn(\structure\Structure $eStructure): Duty => self::getDutyExample(self::getExampleConfiguration($eStructure->conf(Configuration::class), $eStructure)),
				'ui' => MailUi::class
			]
		];

	}

	/**
	 * L'exemple de chaque e-mail dont le rappel est allumé, dans l'ordre de la page : un rappel éteint
	 * n'a pas d'e-mail à personnaliser. La relance des impayés suit le réglage des règlements, qui la
	 * porte, les rappels de la distribution n'existent que rubrique allumée, et le rappel de
	 * permanence que pour une AMAP qui a les permanences.
	 *
	 * @return array<string, \Element> par clé de personnalisation
	 */
	public static function getExamples(Configuration $eConfiguration, \structure\Structure $eStructure): array {

		$eConfigurationExample = self::getExampleConfiguration($eConfiguration, $eStructure);

		$examples = [];

		if($eConfiguration->hasFeature('duties') and $eConfiguration['dutyRemindDays'] !== NULL) {
			$examples[Configuration::CUSTOMIZE_REMIND_DUTY] = self::getDutyExample($eConfigurationExample);
		}

		if($eConfiguration->hasFeature('remind') === FALSE) {
			return $examples;
		}

		if($eConfiguration['remindDistributionDays'] !== NULL) {
			$examples[Configuration::CUSTOMIZE_REMIND_DISTRIBUTION] = self::getDistributionExample($eConfigurationExample);
		}

		if($eConfiguration['remindPaymentDays'] !== NULL) {
			$examples[Configuration::CUSTOMIZE_REMIND_PAYMENT] = self::getPaymentExample($eConfigurationExample);
			$examples[Configuration::CUSTOMIZE_REMIND_UNPAID] = self::getUnpaidExample($eConfigurationExample);
		}

		return $examples;

	}

	/*
	 * Les exemples des quatre e-mails, sur lesquels la page Rappels et le panneau de personnalisation
	 * montrent l'aperçu. Ils sont fabriqués en mémoire et jamais écrits, et ne citent aucun adhérent
	 * réel : un aperçu montré au bureau n'a pas à exposer ce qu'un adhérent doit. Les noms sont des
	 * valeurs d'exemple, comme ceux de `\selling\SaleLib::getExample()`.
	 */

	/**
	 * La carte de la date d'un adhérent, rangée comme `groupHomeByProducer()` la rend : un point de
	 * retrait, un producteur dont le panier porte son contenu annoncé, un autre chez qui une commande
	 * se retire.
	 */
	public static function getDistributionExample(Configuration $eConfiguration): Distribution {

		$eCustomer = self::getExampleCustomer();

		$line = fn(Subscription $eSubscription, float $quantity, DistributionContent $eDistributionContent, \Collection $cSubscriptionDistributionProduct) => new SubscriptionDistribution([
			'subscription' => $eSubscription,
			'status' => SubscriptionDistribution::KEPT,
			'postponedTo' => new Distribution(),
			'quantity' => $quantity,
			'withdrawn' => FALSE,
			'served' => TRUE,
			'cSubscriptionDistributionHosted' => new \Collection(),
			'cSubscriptionDistributionProduct' => $cSubscriptionDistributionProduct,
			'eDistributionContent' => $eDistributionContent,
			'eSaleDue' => new \selling\Sale()
		]);

		$eSubscriptionBasket = self::getExampleSubscription($eCustomer);
		$eSubscriptionBasket['eCustomerHolder'] = new \selling\Customer();

		$eProducerBread = new Producer([
			'id' => 2,
			'producer' => new \structure\Structure(['name' => 'Le Fournil'])
		]);

		$eSubscriptionBread = new Subscription([
			'customer' => $eCustomer,
			'eCustomerHolder' => new \selling\Customer(),
			'product' => new \product\Product(),
			'contract' => new Contract([
				'name' => 'Pain',
				'profile' => Contract::ORDER_BY_DATE,
				'producer' => $eProducerBread
			])
		]);

		$eProducerBasket = self::getExampleProducer();

		$cProducer = new \Collection([
			new Producer([
				'id' => 1,
				'producer' => $eProducerBasket['producer'],
				'severalContracts' => FALSE,
				'picks' => TRUE,
				'cSubscriptionDistribution' => new \Collection([
					$line($eSubscriptionBasket, 1.0, new DistributionContent(['content' => 'Carottes, poireaux, courge butternut et une salade']), new \Collection())
				]),
				'cSubscriptionOrder' => new \Collection()
			]),
			new Producer([
				'id' => 2,
				'producer' => $eProducerBread['producer'],
				'severalContracts' => FALSE,
				'picks' => TRUE,
				'cSubscriptionDistribution' => new \Collection([
					$line($eSubscriptionBread, 0.0, new DistributionContent(), new \Collection([
						new SubscriptionDistributionProduct(['product' => new \product\Product(['name' => 'Pain de campagne']), 'number' => 2.0])
					]))
				]),
				'cSubscriptionOrder' => new \Collection()
			])
		]);

		$eDistribution = self::getExampleDistribution();
		$eDistribution['eConfiguration'] = $eConfiguration;
		$eDistribution['eCustomer'] = $eCustomer;
		$eDistribution['picks'] = TRUE;
		$eDistribution['cProducerOther'] = new \Collection();
		$eDistribution['cPointHome'] = new \Collection([
			new \shop\Point([
				'name' => 'Salle des fêtes',
				'address' => '2 rue de la Mairie',
				'place' => NULL,
				'slotStart' => NULL,
				'slotEnd' => NULL,
				'cProducerHome' => $cProducer
			])
		]);

		return $eDistribution;

	}

	public static function getPaymentExample(Configuration $eConfiguration): Distribution {

		$eCustomer = self::getExampleCustomer();

		$eDistribution = self::getExampleDistribution();
		$eDistribution['eConfiguration'] = $eConfiguration;
		$eDistribution['recipient'] = [
			'customer' => $eCustomer,
			'wallets' => [],
			'sales' => [
				[
					'sale' => new \selling\Sale(['priceIncludingVat' => 24.0]),
					'cSubscription' => new \Collection([self::getExampleSubscription($eCustomer)])
				]
			],
			'eMembership' => new Membership(),
			'membershipTransfer' => FALSE,
			'cDuty' => new \Collection(),
			'links' => []
		];

		return $eDistribution;

	}

	public static function getUnpaidExample(Configuration $eConfiguration): Distribution {

		$eCustomer = self::getExampleCustomer();

		$eDistribution = self::getExampleDistribution('-7 days');
		$eDistribution['eConfiguration'] = $eConfiguration;
		$eDistribution['recipient'] = [
			'customer' => $eCustomer,
			'payers' => [
				[
					'payer' => new \selling\Sale(['priceIncludingVat' => 24.0]),
					'cSubscription' => new \Collection([self::getExampleSubscription($eCustomer)])
				]
			],
			'payments' => [],
			'links' => []
		];

		return $eDistribution;

	}

	public static function getDutyExample(Configuration $eConfiguration): Duty {

		return new Duty([
			'name' => 'Accueil',
			'distribution' => self::getExampleDistribution(),
			'ePoint' => new \shop\Point(),
			'eConfiguration' => $eConfiguration,
			'eCustomer' => self::getExampleCustomer()
		]);

	}

	/**
	 * L'e-mail lit l'AMAP entière, que la configuration ne porte qu'en id : la copie évite de modifier
	 * celle que la structure garde en mémoire pour tous.
	 */
	private static function getExampleConfiguration(Configuration $eConfiguration, \structure\Structure $eStructure): Configuration {

		$eConfigurationExample = clone $eConfiguration;
		$eConfigurationExample['amap'] = $eStructure;

		return $eConfigurationExample;

	}

	/**
	 * Une distribution de 18 h à 19 h 30, sans point de retrait, dans une semaine pour les rappels qui
	 * l'annoncent et passée d'une semaine pour la relance des impayés, qui part après elle.
	 */
	private static function getExampleDistribution(string $shift = '+7 days'): Distribution {

		return new Distribution([
			'shopDate' => new \shop\Date(['deliveryDate' => date('Y-m-d', \Clock::shift($shift))]),
			'withYear' => FALSE,
			'slotStart' => '18:00:00',
			'slotEnd' => '19:30:00',
			'cPoint' => new \Collection(),
			'daysBefore' => 7
		]);

	}

	private static function getExampleCustomer(): \selling\Customer {

		return new \selling\Customer([
			'firstName' => 'Camille',
			'lastName' => 'Martin',
			'name' => 'Camille Martin'
		]);

	}

	private static function getExampleProducer(): Producer {

		return new Producer([
			'producer' => new \structure\Structure(['name' => 'Julien Lepois'])
		]);

	}

	private static function getExampleSubscription(\selling\Customer $eCustomer): Subscription {

		return new Subscription([
			'customer' => $eCustomer,
			'product' => new \product\Product(['name' => 'Panier de légumes']),
			'contract' => new Contract([
				'name' => 'Légumes',
				'profile' => Contract::SEASON_BASKET,
				'producer' => self::getExampleProducer()
			])
		]);

	}

}
?>
