<?php
namespace amap;

/**
 * Les trois courriels que les permanences font partir : le rappel à l'inscrit, l'alerte au bureau et
 * l'annonce d'un désistement tardif. Et les deux d'une souscription signée : l'accusé à l'adhérent,
 * au nom du producteur, et la copie au producteur, au nom du logiciel. Et celui qui annonce à un
 * producteur de nouvelles distributions, au nom de l'AMAP. Et les trois d'un changement de
 * formule : la demande au producteur, au nom du logiciel, puis son accord ou son refus à l'adhérent,
 * au nom du producteur. Et le contenu du panier annoncé par le producteur, à l'adhérent, au nom de
 * l'AMAP (G9-31). Et ceux du retrait d'un adhérent : la demande d'annulation au producteur, au nom du
 * logiciel, l'annonce à l'adhérent, au nom de l'AMAP, puis, quand le bureau déduit les paniers malgré
 * le refus du producteur, l'annonce à l'adhérent et au producteur, au nom de l'AMAP.
 * Et ceux de l'annulation d'une distribution par le bureau : aux adhérents et aux producteurs qui
 * y avaient des paniers quand il choisit de les prévenir, et toujours aux inscrits de ses
 * permanences, au nom de l'AMAP.
 *
 * Le texte vit ici et non dans les Libs qui l'envoient, parce qu'il est de la présentation : `s()` et
 * `p()` n'ont pas leur place dans un `.l.php`, et `framework/dev/test/LayerSentinel.t.php` le
 * contrôle. Symétriquement, cette classe n'appelle aucun `*Lib` : la distribution arrive déjà garnie
 * de son point de retrait, posé par la passe qui l'a lue.
 *
 * **Le destinataire décide du gabarit**, et non le lot. C'est la règle que `shop/ui/Mail.u.php` tient
 * sur ses dix envois : gabarit du logiciel quand la structure est destinataire (`:46`, `:85`, `:375`,
 * `:401`), gabarit de la structure quand c'est son client (`:171`, `:207`, `:243`, `:298`, `:323`,
 * `:357`). Ici, le rappel et le désistement vont aux adhérents, donc l'AMAP leur parle en son nom
 * (`\main\MailStructureUi`) ; l'alerte va au bureau, qui est l'utilisateur du logiciel, donc le logiciel
 * lui parle au sien (`\main\MailSoftwareUi`). Ce modèle ne dit rien du pied : les quatre envois de
 * `shop` à la structure passent tous `footer: FALSE`. Le pied de l'alerte vient de ce que
 * `\main\MailSoftwareUi` en dit (`SoftwareAi.u.php:16-18`), la documentation et la foire aux questions
 * s'adressant aux utilisateurs du logiciel, ce qu'un bureau est.
 *
 * Les deux courriels du collectif portent chacun leur raison en note de pied, par l'argument `after`
 * de `formatRows()`, et ces deux phrases ne se factorisent **pas** : le rappel va à la personne
 * inscrite, l'annonce du désistement à tout le collectif, et « vous êtes inscrit·e à une permanence »
 * serait faux pour la seconde. Un pied commun paraîtrait propre et rendrait un des deux mensonger.
 *
 * `formatRows()` sert plutôt que `format()` parce que les deux courriels du collectif portent un bloc
 * de faits et un bouton : `format()` passe son corps à `nl2br()` dans une cellule unique, où ni l'un
 * ni l'autre ne peuvent tenir sans châssis écrit à la main.
 */
class MailUi {

	/**
	 * Le rappel à une personne inscrite, quelques jours avant sa permanence.
	 *
	 * Il dit de répondre à l'e-mail plutôt que de renvoyer au seul bouton : le rappel peut partir
	 * **après** la fermeture des inscriptions, quand `dutyRemindDays` est plus petit que
	 * `dutySignupDays`, et la page ne montre alors plus qu'une lecture. La réponse arrive au bureau,
	 * qui est le `setReplyTo` de l'envoi.
	 *
	 * Le texte salue l'inscrit, comme les autres rappels : chaque inscrit reçoit sa propre copie du poste.
	 */
	public static function getDutyRemindMail(Duty $eDuty, \mail\Customize $eCustomize): array {

		$footer = s("Vous recevez ce message parce que vous tenez une permanence.");

		return self::getCustomizedRemindMail(Configuration::CUSTOMIZE_REMIND_DUTY, $eDuty, $eCustomize, $footer);

	}

	/**
	 * L'alerte au bureau quand une distribution approche avec des postes vides. Un seul courriel par
	 * distribution, à l'adresse légale du collectif.
	 *
	 * Les postes à pourvoir sont une liste et non des entrées de faits : deux postes d'une même date
	 * peuvent porter le même nom, et une clé de tableau ne se répète pas.
	 *
	 * Le pied dit où éteindre l'alerte, sur le modèle de `quotation\MailUi::getMonthlyMail()` : le
	 * réglage se cherche là où l'envoi agace. Sans lui, un délai qui se laisse vider passerait pour un
	 * principe.
	 *
	 * Seul des trois à ne pas porter la ligne « vous recevez ce message parce que… » de la maquette :
	 * elle mettait le nom de l'AMAP devant une phrase adressée à son bureau, alors que l'expéditeur
	 * est le logiciel, qui dit déjà qui il est dans son pied.
	 *
	 * D'où la ligne de faits « AMAP », qu'aucun des deux autres ne porte : eux nomment l'AMAP dans
	 * leur en-tête et dans leur note de pied, alors qu'ici l'en-tête est celui du logiciel et que
	 * l'envoi ne pose pas de `setFromName`. Sans elle, un bureau qui suit plusieurs collectifs ouvre le
	 * lien pour savoir duquel on lui parle.
	 */
	public static function getDutyAlertMail(Configuration $eConfiguration, Distribution $eDistribution): array {

		$eStructure = $eConfiguration['amap'];

		$date = self::getDate($eDistribution);
		$unstaffed = $eDistribution['unstaffed'];

		$lines = [];

		foreach($eDistribution['cDuty'] as $eDuty) {

			if($eDuty['free'] <= 0) {
				continue;
			}

			$lines[] = p("Il manque {value} personne sur {places} au poste {duty}", "Il manque {value} personnes sur {places} au poste {duty}", $eDuty['free'], [
				'places' => $eDuty['places'],
				'duty' => encode($eDuty['name'])
			]);

		}

		$content = '<p>'.s("Bonjour,").'</p>';
		$content .= '<p>'.p("La distribution du {date} approche et un poste de permanence n'est pas pourvu.", "La distribution du {date} approche et {value} postes de permanence ne sont pas pourvus.", $unstaffed, ['date' => $date]).'</p>';
		$content .= '<p><b>'.s("Les postes à pourvoir").'</b><br/>'.implode('<br/>', $lines).'</p>';

		$facts = [s("AMAP") => encode($eStructure['name'])] + array_column(self::getFacts($eDistribution), 1, 0);

		return \main\MailSoftwareUi::format(
			p("Un poste de permanence non pourvu pour le {date}", "{value} postes de permanence non pourvus pour le {date}", $unstaffed, ['date' => $date]),
			$content,
			facts: $facts,
			buttonLabel: s("Ouvrir les permanences"),
			buttonUrl: \Lime::getUrl().DutyUi::urlList($eStructure),
			asideTitle: s("Cet e-mail arrive trop tôt ?"),
			asideText: s("Réglez le délai dans les <settings>envois automatiques de la page des permanences</settings>. Laissez le champ vide pour ne plus recevoir cette alerte.", [
				'settings' => \main\MailSoftwareUi::linkTag(\Lime::getUrl().ConfigurationUi::urlDuty($eStructure))
			])
		);

	}

	/**
	 * Le récapitulatif de la veille, au bureau d'une AMAP sans boutique en ligne, dans le gabarit du
	 * logiciel comme l'alerte : sans boutique, aucune commande n'arrive en dehors des contrats, et une
	 * commande par date devient une vente de la distribution comme un panier. Le texte ne parle donc
	 * que des ventes nées pour la distribution et des produits à distribuer.
	 */
	public static function getEveMail(Distribution $eDistribution, \shop\Date $eShopDate, array $sales, \Collection $cItem): array {

		$eStructure = $eShopDate['structure'];

		$arguments = ['date' => \util\DateUi::numeric($eShopDate['deliveryDate'])];

		$content = '<p>'.s("Bonjour,").'</p>';
		$content .= '<p>'.p("La distribution du {date} compte {value} vente de vos producteurs.", "La distribution du {date} compte {value} ventes de vos producteurs.", $sales['number'], $arguments).'</p>';

		$after = '<p><b>'.s("Les produits à distribuer").'</b><br/>'.nl2br(\mail\CustomizeUi::getShopProducts($cItem)).'</p>';

		return \main\MailSoftwareUi::format(
			p("{value} vente pour la distribution du {date}", "{value} ventes pour la distribution du {date}", $sales['number'], $arguments),
			$content,
			facts: [
				s("AMAP") => encode($eStructure['name']),
				s("Nombre de ventes") => $sales['number'],
			],
			buttonLabel: s("Ouvrir la feuille de distribution"),
			buttonUrl: \Lime::getUrl().SheetUi::url($eDistribution),
			contentAfter: $after,
			footer: FALSE
		);

	}

	/**
	 * Le poste qu'un désistement libère alors que les inscriptions sont closes, annoncé au bureau et à
	 * tout le collectif.
	 *
	 * La personne qui se désiste n'est pas nommée : le fait est le poste libre, et le coût de l'erreur
	 * serait un adhérent désigné devant tout le collectif. Un seul texte pour les deux destinataires,
	 * le `setReplyTo` étant l'adresse du bureau dans les deux cas.
	 */
	public static function getDutyWithdrawalMail(Configuration $eConfiguration, Duty $eDuty): array {

		$eStructure = $eConfiguration['amap'];
		$eDistribution = $eDuty['distribution'];

		$date = self::getDate($eDistribution);

		$before = s("Bonjour,")."\n\n".s("Une personne ne peut plus tenir sa permanence à la distribution du {date}, et le délai d'inscription est passé.", ['date' => $date]);
		$after = s("Pour tenir ce poste, répondez à cet e-mail et nous vous inscrirons.");

		$reason = s("Vous recevez ce message parce que vous adhérez à l'AMAP.");

		$facts = self::getFacts($eDistribution, $eDuty);
		$buttonLabel = s("Voir les permanences");
		$buttonUrl = \Lime::getUrl().VolunteerUi::url($eStructure);

		$text = \main\MailStructureUi::toText($before)."\n\n";
		$text .= \main\MailStructureUi::getItemsText($facts)."\n";
		$text .= \main\MailStructureUi::toText($after)."\n\n";
		$text .= $buttonLabel."\n".$buttonUrl."\n\n";
		$text .= \main\MailStructureUi::toText($reason);

		$rows = self::getTitle(s("Un poste de permanence se libère"));
		$rows .= \main\MailStructureUi::getText(nl2br($before));
		$rows .= \main\MailStructureUi::getItems($facts);
		$rows .= \main\MailStructureUi::getText(nl2br($after));
		$rows .= \main\MailStructureUi::getAction($buttonLabel, $buttonUrl);

		return \main\MailStructureUi::formatRows($eStructure, s("Un poste de permanence se libère pour le {date}", ['date' => $date]), $text, $rows, after: $reason);

	}

	/**
	 * L'accusé de souscription, au nom du producteur, à l'adhérent dont la souscription vient d'être
	 * signée, par lui ou pour lui. Le gabarit est celui de la structure, puisque c'est son client.
	 *
	 * Le document d'engagement est lié et jamais joint (règle 6 du cadrage G3) : il se régénère à jour
	 * depuis la fiche, là où une pièce jointe se figerait au jour de la signature. Le bouton vers la
	 * fiche ne paraît que pour un adhérent qui a un compte, la fiche demandant une connexion ;
	 * l'adhérent sans compte est invité à répondre, et la réponse va au producteur.
	 *
	 * Aucun échéancier : le document le porte, et l'accusé n'en dit pas plus que lui.
	 */
	public static function getSubscriptionSignedMail(Subscription $eSubscription): array {

		$eContract = $eSubscription['contract'];
		$eStructureProducer = $eContract['producer']['producer'];
		$eStructureAmap = $eContract['producer']['amap'];

		$before = s("Bonjour,")."\n\n".s("Votre souscription au contrat « {contract} » de {producer} est signée depuis le {date}.", [
			'contract' => encode($eContract['name']),
			'producer' => encode($eStructureProducer['name']),
			'date' => \util\DateUi::textual($eSubscription['signedAt'], \util\DateUi::DATE)
		]);

		$facts = self::getSubscriptionFacts($eSubscription);
		$reason = s("Vous recevez ce message parce que vous avez désormais une souscription signée à votre nom.");

		$title = s("Votre souscription est signée");

		$text = \main\MailStructureUi::toText($before)."\n\n";
		$text .= \main\MailStructureUi::getItemsText($facts)."\n";

		$rows = self::getTitle($title);
		$rows .= \main\MailStructureUi::getText(nl2br($before));
		$rows .= \main\MailStructureUi::getItems($facts);

		if($eSubscription['customer']['user']->notEmpty()) {

			$after = s("Vous pouvez télécharger le document d'engagement depuis votre souscription.");
			$buttonLabel = s("Voir ma souscription");
			$buttonUrl = \Lime::getUrl().SubscriptionUi::urlSubscription($eStructureAmap, $eSubscription);

			$text .= \main\MailStructureUi::toText($after)."\n\n";
			$text .= $buttonLabel."\n".$buttonUrl."\n\n";

			$rows .= \main\MailStructureUi::getText($after);
			$rows .= \main\MailStructureUi::getAction($buttonLabel, $buttonUrl);

		} else {

			$after = s("Pour recevoir le document d'engagement, répondez à cet e-mail.");

			$text .= \main\MailStructureUi::toText($after)."\n\n";

			$rows .= \main\MailStructureUi::getText($after);

		}

		$text .= \main\MailStructureUi::toText($reason);

		$subject = s("Votre souscription à « {value} » est signée", $eContract['name']);

		return \main\MailStructureUi::formatRows($eStructureProducer, $subject, $text, $rows, after: $reason);

	}

	/**
	 * L'invitation à re-souscrire, au premier envoi comme aux relances. Le brouillon reprend le
	 * contrat précédent, et l'adhérent le signe lui-même : rien n'est engagé tant qu'il ne l'a pas fait.
	 *
	 * `$url` mène au brouillon, ou à l'invitation à rejoindre le collectif pour un adhérent qui n'a pas
	 * encore de compte (`SubscriptionLib::notifyRenewal()`) : le bouton dit lequel des deux.
	 */
	public static function getRenewalMail(Subscription $eSubscription, string $url): array {

		$eContract = $eSubscription['contract'];
		$eStructureProducer = $eContract['producer']['producer'];
		$eStructureAmap = $eContract['producer']['amap'];

		$before = s("Bonjour,")."\n\n".s("Le contrat « {contract} » de {producer} est reconduit, {period}. {producer} a repris votre souscription au contrat précédent, elle attend votre signature.", [
			'contract' => encode($eContract['name']),
			'producer' => encode($eStructureProducer['name']),
			'period' => ContractUi::getPeriod($eContract)
		]);

		$facts = self::getSubscriptionFacts($eSubscription);

		if($eSubscription['customer']['user']->notEmpty()) {
			$buttonLabel = s("Voir ma souscription");
			$after = s("Si vous ne reprenez pas ce contrat, répondez à cet e-mail.");
		} else {
			$buttonLabel = s("Rejoindre l'AMAP");
			$after = s("Une fois votre compte créé, la souscription vous attend dans l'onglet Contrats de votre espace sur {amap}. Si vous ne reprenez pas ce contrat, répondez à cet e-mail.", ['amap' => encode($eStructureAmap['name'])]);
		}

		$reason = s("Vous recevez ce message parce que vous aviez souscrit au contrat précédent.");

		$title = s("Le contrat est reconduit");

		$text = \main\MailStructureUi::toText($before)."\n\n";
		$text .= \main\MailStructureUi::getItemsText($facts)."\n";
		$text .= \main\MailStructureUi::toText($after)."\n\n";
		$text .= $buttonLabel."\n".$url."\n\n";
		$text .= \main\MailStructureUi::toText($reason);

		$rows = self::getTitle($title);
		$rows .= \main\MailStructureUi::getText(nl2br($before));
		$rows .= \main\MailStructureUi::getItems($facts);
		$rows .= \main\MailStructureUi::getText($after);
		$rows .= \main\MailStructureUi::getAction($buttonLabel, $url);

		$subject = s("Votre souscription au contrat « {value} » attend votre signature", $eContract['name']);

		return \main\MailStructureUi::formatRows($eStructureAmap, $subject, $text, $rows, after: $reason);

	}

	/**
	 * La relance du producteur à un adhérent dont des chèques manquent (`SubscriptionPaymentLib::remindChecks()`) :
	 * une ligne par contrat, avec le nombre de chèques, leur somme et leur ordre. `$rows` porte les lignes de
	 * l'adhérent dans le groupe « Chèques à remettre », chacune avec sa souscription lue pour l'e-mail.
	 *
	 * @param list<array{eSubscription: Subscription, remaining: int, amount: float}> $rows
	 */
	public static function getCheckRemindMail(array $rows): array {

		$eSubscription = $rows[0]['eSubscription'];
		$eStructureProducer = $eSubscription['contract']['producer']['producer'];
		$eStructureAmap = $eSubscription['contract']['producer']['amap'];

		$before = s("Bonjour,")."\n\n".s("{producer} attend encore vos chèques pour les échéances suivantes. Vous pouvez les remettre à {producer} ou à votre référent à la prochaine distribution.", [
			'producer' => encode($eStructureProducer['name'])
		]);

		$facts = [];

		foreach($rows as $row) {

			$eContract = $row['eSubscription']['contract'];

			$value = s("{count}, {amount}", [
				'count' => p("{value} chèque", "{value} chèques", $row['remaining']),
				'amount' => \util\TextUi::money($row['amount'])
			]);

			if($eContract['paymentCheckOrder'] !== NULL) {
				$value .= ', '.s("à l'ordre de {value}", encode($eContract['paymentCheckOrder']));
			}

			$facts[] = [encode($eContract['name']), $value];

		}

		$buttonLabel = s("Voir mes règlements");
		$url = \Lime::getUrl().HomeUi::urlSpace($eStructureAmap, 'payment');

		$reason = s("Vous recevez ce message parce que vous avez souscrit à ces contrats.");

		$title = s("Vos chèques à remettre");

		$text = \main\MailStructureUi::toText($before)."\n\n";
		$text .= \main\MailStructureUi::getItemsText($facts)."\n";
		$text .= $buttonLabel."\n".$url."\n\n";
		$text .= \main\MailStructureUi::toText($reason);

		$rows = self::getTitle($title);
		$rows .= \main\MailStructureUi::getText(nl2br($before));
		$rows .= \main\MailStructureUi::getItems($facts);
		$rows .= \main\MailStructureUi::getAction($buttonLabel, $url);

		$subject = s("Vos chèques à remettre à {value}", $eStructureProducer['name']);

		return \main\MailStructureUi::formatRows($eStructureAmap, $subject, $text, $rows, after: $reason);

	}

	/**
	 * La copie d'un contrat est ouverte : l'adhérent qui avait signé l'original retrouve sa souscription
	 * reprise dans l'onglet Contrats de son espace, et la signe ou la décline de là (`ContractLib::notifyContinuation()`).
	 * Rien n'est écrit pour lui avant ce geste, l'e-mail ne promet donc aucune place. Il ne promet pas
	 * non plus de pouvoir décliner : seule une ligne prête à reprendre le propose, et l'e-mail part
	 * aussi à ceux dont la ligne est écartée (`SubscriptionUi`, `CONTINUATION_READY`).
	 */
	public static function getContinuationMail(Contract $eContract): array {

		$eStructureProducer = $eContract['producer']['producer'];
		$eStructureAmap = $eContract['producer']['amap'];

		$url = \Lime::getUrl().SubscriptionUi::urlContracts($eStructureAmap);

		$before = s("Bonjour,")."\n\n".s("Le contrat « {contract} » de {producer} est reconduit, {period}. Vous pouvez y souscrire depuis l'onglet Contrats de votre espace sur {amap}. Votre souscription au contrat précédent vous y attend, remplie d'avance, à relire avant de signer. Vous ne pouvez pas toujours la reprendre, par exemple si {producer} ne propose plus un de vos produits ou votre lieu de distribution, ou si le contrat est complet.", [
			'contract' => encode($eContract['name']),
			'producer' => encode($eStructureProducer['name']),
			'period' => ContractUi::getPeriod($eContract),
			'amap' => encode($eStructureAmap['name'])
		]);

		$buttonLabel = s("Voir mes contrats");
		$reason = s("Vous recevez ce message parce que vous aviez souscrit au contrat précédent.");

		$text = \main\MailStructureUi::toText($before)."\n\n";
		$text .= $buttonLabel."\n".$url."\n\n";
		$text .= \main\MailStructureUi::toText($reason);

		$rows = self::getTitle(s("Le contrat est reconduit"));
		$rows .= \main\MailStructureUi::getText(nl2br($before));
		$rows .= \main\MailStructureUi::getAction($buttonLabel, $url);

		$subject = s("Le contrat « {value} » est reconduit", $eContract['name']);

		return \main\MailStructureUi::formatRows($eStructureAmap, $subject, $text, $rows, after: $reason);

	}

	/**
	 * La copie d'une nouvelle souscription au producteur qui l'a demandée (R-73). Il est utilisateur
	 * du logiciel, donc le logiciel lui parle, et l'aparté dit où l'éteindre.
	 */
	public static function getSubscriptionSignedCopyMail(Subscription $eSubscription): array {

		$eContract = $eSubscription['contract'];
		$eProducer = $eContract['producer'];
		$eStructureProducer = $eProducer['producer'];
		$eStructureAmap = $eProducer['amap'];

		$customer = $eSubscription['customer']->getName();

		$content = '<p>'.s("Bonjour,").'</p>';
		$content .= '<p>'.s("{customer} a souscrit au contrat « {contract} » dans {amap}, le {date}.", [
			'customer' => encode($customer),
			'contract' => encode($eContract['name']),
			'amap' => encode($eStructureAmap['name']),
			'date' => \util\DateUi::textual($eSubscription['signedAt'], \util\DateUi::DATE)
		]).'</p>';

		$facts = [s("Adhérent") => encode($customer)] + array_column(self::getSubscriptionFacts($eSubscription), 1, 0);

		return \main\MailSoftwareUi::format(
			s("Nouvelle souscription de {customer} au contrat « {contract} »", ['customer' => $customer, 'contract' => $eContract['name']]),
			$content,
			facts: $facts,
			buttonLabel: s("Voir la souscription"),
			buttonUrl: \Lime::getUrl().SubscriptionUi::url($eStructureProducer, $eSubscription),
			asideTitle: s("Vous ne voulez plus recevoir ces copies ?"),
			asideText: s("Vous les coupez dans l'onglet <settings>Paramétrage de cette AMAP</settings>.", [
				'settings' => \main\MailSoftwareUi::linkTag(\Lime::getUrl().ProducerUi::urlDelivery($eStructureProducer, $eProducer))
			])
		);

	}

	/**
	 * La demande de changement de formule au producteur, qui doit y répondre : ce qu'elle change à ce
	 * qu'il livre et à la saison, au jour de la demande, et le bouton vers son accueil AMAP, où il
	 * accepte ou refuse.
	 */
	public static function getSubscriptionRequestCreatedMail(SubscriptionRequest $eSubscriptionRequest): array {

		$eSubscription = $eSubscriptionRequest['subscription'];
		$eContract = $eSubscription['contract'];
		$eProducer = $eContract['producer'];

		$customer = $eSubscription['customer']->getName();

		$content = '<p>'.s("Bonjour,").'</p>';
		$content .= '<p>'.s("{customer} demande à changer de produit sur le contrat « {contract} » dans {amap}. Vous acceptez ou refusez depuis votre page de l'AMAP.", [
			'customer' => encode($customer),
			'contract' => encode($eContract['name']),
			'amap' => encode($eProducer['amap']['name'])
		]).'</p>';

		return \main\MailSoftwareUi::format(
			s("Demande de changement de produit de {customer}", ['customer' => $customer]),
			$content,
			facts: array_column(self::getSubscriptionRequestFacts($eSubscriptionRequest), 1, 0),
			buttonLabel: s("Répondre à la demande"),
			buttonUrl: \Lime::getUrl().ListUi::urlAmap($eProducer['producer'], $eProducer)
		);

	}

	/**
	 * L'annulation que le bureau demande au producteur en retirant l'adhérent de l'AMAP : la date d'où
	 * elle part, et le bouton vers son accueil AMAP, où il répond comme à un changement de formule.
	 */
	public static function getSubscriptionRequestCancelMail(SubscriptionRequest $eSubscriptionRequest): array {

		$eSubscription = $eSubscriptionRequest['subscription'];
		$eContract = $eSubscription['contract'];
		$eProducer = $eContract['producer'];

		$customer = $eSubscription['customer']->getName();

		$content = '<p>'.s("Bonjour,").'</p>';
		$content .= '<p>'.s("{customer} ne fait plus partie de {amap}, qui vous demande d'annuler sa souscription au contrat « {contract} ». Vous acceptez ou refusez depuis votre page de l'AMAP.", [
			'customer' => encode($customer),
			'contract' => encode($eContract['name']),
			'amap' => encode($eProducer['amap']['name'])
		]).'</p>';

		$facts = [
			s("À partir du") => SubscriptionRequestUi::getDistributionDate($eSubscriptionRequest['distribution'])
		];

		return \main\MailSoftwareUi::format(
			s("Demande d'annulation de la souscription de {customer}", ['customer' => $customer]),
			$content,
			facts: $facts,
			buttonLabel: s("Répondre à la demande"),
			buttonUrl: \Lime::getUrl().ListUi::urlAmap($eProducer['producer'], $eProducer)
		);

	}

	/**
	 * L'arrêt que l'adhérent demande, au producteur qui doit y répondre : la date qu'il a choisie, puis
	 * ce que l'accord retirerait à la saison, comme sur la carte de son accueil AMAP.
	 */
	public static function getSubscriptionRequestStopMail(SubscriptionRequest $eSubscriptionRequest): array {

		$eSubscription = $eSubscriptionRequest['subscription'];
		$eContract = $eSubscription['contract'];
		$eProducer = $eContract['producer'];

		$customer = $eSubscription['customer']->getName();

		$content = '<p>'.s("Bonjour,").'</p>';
		$content .= '<p>'.s("{customer} demande à arrêter sa souscription au contrat « {contract} » de {amap}. Vous acceptez ou refusez depuis votre page de l'AMAP.", [
			'customer' => encode($customer),
			'contract' => encode($eContract['name']),
			'amap' => encode($eProducer['amap']['name'])
		]).'</p>';

		$facts = [
			s("À partir du") => SubscriptionRequestUi::getDistributionDate($eSubscriptionRequest['distribution']),
			s("Nouveau montant du contrat") => \util\TextUi::money($eSubscriptionRequest['amountSeasonCanceled'])
		];

		return \main\MailSoftwareUi::format(
			s("Demande d'arrêt de la souscription de {customer}", ['customer' => $customer]),
			$content,
			facts: $facts,
			buttonLabel: s("Répondre à la demande"),
			buttonUrl: \Lime::getUrl().ListUi::urlAmap($eProducer['producer'], $eProducer)
		);

	}

	/**
	 * L'arrêt accepté, à l'adhérent qui l'a demandé, au nom du producteur : la date d'où ses paniers
	 * s'arrêtent, celle de l'accord, qui a pu glisser depuis la demande.
	 */
	public static function getSubscriptionRequestStopAcceptedMail(SubscriptionRequest $eSubscriptionRequest): array {

		$eSubscription = $eSubscriptionRequest['subscription'];
		$eStructureProducer = $eSubscription['contract']['producer']['producer'];

		$before = s("Bonjour,")."\n\n".s("{producer} a accepté d'arrêter votre souscription au contrat « {contract} ».", [
			'producer' => encode($eStructureProducer['name']),
			'contract' => encode($eSubscription['contract']['name'])
		]);

		$facts = [[s("Plus de distribution à partir du"), SubscriptionRequestUi::getDistributionDate($eSubscriptionRequest['distribution'])]];

		$title = s("Votre souscription s'arrête");
		$subject = s("Votre souscription à « {value} » s'arrête", $eSubscription['contract']['name']);

		return self::getSubscriptionRequestAnswerMail($eSubscriptionRequest, $title, $subject, $before, $facts, s("Vous recevez ce message parce que vous avez demandé à arrêter votre souscription."));

	}

	/**
	 * L'arrêt refusé, à l'adhérent, avec le mot du producteur, que le refus exige.
	 */
	public static function getSubscriptionRequestStopRefusedMail(SubscriptionRequest $eSubscriptionRequest): array {

		$eSubscription = $eSubscriptionRequest['subscription'];
		$eStructureProducer = $eSubscription['contract']['producer']['producer'];

		$before = s("Bonjour,")."\n\n".s("{producer} a refusé d'arrêter votre souscription au contrat « {contract} ». Elle continue sans changement.", [
			'producer' => encode($eStructureProducer['name']),
			'contract' => encode($eSubscription['contract']['name'])
		]);

		$facts = [[s("Le mot de {value}", encode($eStructureProducer['name'])), \util\TextUi::multiline($eSubscriptionRequest['refusedReason'])]];

		$title = s("Votre souscription continue");
		$subject = s("Votre demande d'arrêt pour « {value} » est refusée", $eSubscription['contract']['name']);

		return self::getSubscriptionRequestAnswerMail($eSubscriptionRequest, $title, $subject, $before, $facts, s("Vous recevez ce message parce que vous avez demandé à arrêter votre souscription."));

	}

	/**
	 * L'annulation acceptée, à l'adhérent, au nom du producteur : la date d'où ses paniers s'arrêtent.
	 */
	public static function getSubscriptionRequestCancelAcceptedMail(SubscriptionRequest $eSubscriptionRequest): array {

		$eSubscription = $eSubscriptionRequest['subscription'];
		$eStructureProducer = $eSubscription['contract']['producer']['producer'];
		$producer = encode($eStructureProducer['name']);

		$before = s("Bonjour,")."\n\n".s("{producer} a accepté d'annuler votre souscription au contrat « {contract} », comme {amap} l'a demandé en vous sortant de l'AMAP.", [
			'producer' => $producer,
			'contract' => encode($eSubscription['contract']['name']),
			'amap' => encode($eSubscription['contract']['producer']['amap']['name'])
		]);

		$facts = [[s("Plus de distribution à partir du"), SubscriptionRequestUi::getDistributionDate($eSubscriptionRequest['distribution'])]];

		$title = s("Votre souscription est annulée");
		$subject = s("Votre souscription à « {value} » est annulée", $eSubscription['contract']['name']);
		$reason = s("Vous recevez ce message parce que vous aviez souscrit à ce contrat.");

		$text = \main\MailStructureUi::toText($before)."\n\n";
		$text .= \main\MailStructureUi::getItemsText($facts)."\n";
		$text .= \main\MailStructureUi::toText($reason);

		$rows = self::getTitle($title);
		$rows .= \main\MailStructureUi::getText(nl2br($before));
		$rows .= \main\MailStructureUi::getItems($facts);

		return \main\MailStructureUi::formatRows($eStructureProducer, $subject, $text, $rows, after: $reason);

	}

	/**
	 * L'annulation refusée, à l'adhérent seul, au nom du producteur, avec son mot, que le refus exige.
	 * L'e-mail de son retrait lui a dit que le producteur répondrait (`getCustomerRetiredMail()`) :
	 * celui-ci lui apprend qu'il reste engagé. Le bureau lit le refus sur la fiche de la souscription.
	 */
	public static function getSubscriptionRequestCancelRefusedMail(SubscriptionRequest $eSubscriptionRequest): array {

		$eSubscription = $eSubscriptionRequest['subscription'];
		$eStructureProducer = $eSubscription['contract']['producer']['producer'];

		$before = s("Bonjour,")."\n\n".s("En vous sortant de l'AMAP, {amap} a demandé à {producer} d'annuler votre souscription au contrat « {contract} ». Le producteur a refusé. Votre souscription continue sans changement : vous recevez vos paniers et vous les payez comme le contrat le prévoit.", [
			'producer' => encode($eStructureProducer['name']),
			'contract' => encode($eSubscription['contract']['name']),
			'amap' => encode($eSubscription['contract']['producer']['amap']['name'])
		]);

		// La réponse à l'e-mail va au producteur quand il a une adresse (`SubscriptionRequestLib::notifyAnswered()`).
		if($eStructureProducer['legalEmail'] !== NULL) {
			$before .= "\n\n".s("Pour en parler avec le producteur, répondez à cet e-mail.");
		}

		$facts = [];

		if($eSubscriptionRequest['eDistributionLast']->notEmpty()) {
			$facts[] = [s("Dernière distribution"), SubscriptionRequestUi::getDistributionDate($eSubscriptionRequest['eDistributionLast'])];
		}

		$facts[] = [s("Le mot de {value}", encode($eStructureProducer['name'])), \util\TextUi::multiline($eSubscriptionRequest['refusedReason'])];

		$title = s("Votre souscription continue");
		$subject = s("Votre souscription à « {value} » continue malgré votre sortie de l'AMAP", $eSubscription['contract']['name']);

		return self::getSubscriptionRequestAnswerMail($eSubscriptionRequest, $title, $subject, $before, $facts, s("Vous recevez ce message parce que vous avez souscrit à ce contrat."));

	}

	/**
	 * Un geste du bureau sur une souscription, au producteur qui la livre, au nom de l'AMAP : il est
	 * toujours prévenu, le bureau ayant agi sur ce qu'il livre et facture
	 * (`SubscriptionLib::notifyByAmap()`).
	 */
	public static function getSubscriptionByAmapProducerMail(Subscription $eSubscription, string $gesture): array {

		$eStructureAmap = $eSubscription['contract']['producer']['amap'];

		$values = [
			'amap' => encode($eStructureAmap['name']),
			'customer' => encode($eSubscription['customer']->getName()),
			'contract' => encode($eSubscription['contract']['name'])
		];

		$before = s("Bonjour,")."\n\n".match($gesture) {
			SubscriptionLib::BY_AMAP_CANCEL => s("{amap} a résilié la souscription de {customer} au contrat « {contract} ». Vous ne livrez plus cet adhérent après la dernière distribution prise.", $values),
			SubscriptionLib::BY_AMAP_PRODUCT => s("{amap} a changé le produit de {customer} au contrat « {contract} ».", $values),
			SubscriptionLib::BY_AMAP_PAYMENT => s("{amap} a changé le règlement de {customer} au contrat « {contract} ».", $values)
		};

		$subjectValues = ['amap' => $eStructureAmap['name'], 'customer' => $eSubscription['customer']->getName()];

		[$title, $subject] = match($gesture) {
			SubscriptionLib::BY_AMAP_CANCEL => [s("Souscription résiliée par l'AMAP"), s("{amap} résilie la souscription de {customer}", $subjectValues)],
			SubscriptionLib::BY_AMAP_PRODUCT => [s("Produit changé par l'AMAP"), s("{amap} change le produit de {customer}", $subjectValues)],
			SubscriptionLib::BY_AMAP_PAYMENT => [s("Règlement changé par l'AMAP"), s("{amap} change le règlement de {customer}", $subjectValues)]
		};

		$reason = s("Vous recevez ce message parce que vous livrez ce contrat.");

		return self::getSubscriptionByAmapMail($eStructureAmap, $title, $subject, $before, self::getSubscriptionByAmapFacts($eSubscription, $gesture), $reason);

	}

	/**
	 * Le même geste, à l'adhérent, quand le bureau a choisi de le prévenir.
	 */
	public static function getSubscriptionByAmapCustomerMail(Subscription $eSubscription, string $gesture): array {

		$eStructureAmap = $eSubscription['contract']['producer']['amap'];

		$values = [
			'amap' => encode($eStructureAmap['name']),
			'contract' => encode($eSubscription['contract']['name']),
			'producer' => encode($eSubscription['contract']['producer']['producer']['name'])
		];

		$before = s("Bonjour,")."\n\n".match($gesture) {
			SubscriptionLib::BY_AMAP_CANCEL => s("Le bureau de {amap} a résilié votre souscription au contrat « {contract} » de {producer}. Votre souscription s'arrête après la dernière distribution prise.", $values),
			SubscriptionLib::BY_AMAP_PRODUCT => s("Le bureau de {amap} a changé le produit de votre souscription au contrat « {contract} » de {producer}.", $values),
			SubscriptionLib::BY_AMAP_PAYMENT => s("Le bureau de {amap} a changé le règlement de votre souscription au contrat « {contract} » de {producer}.", $values)
		};

		$subjectValues = ['amap' => $eStructureAmap['name'], 'contract' => $eSubscription['contract']['name']];

		[$title, $subject] = match($gesture) {
			SubscriptionLib::BY_AMAP_CANCEL => [s("Souscription résiliée"), s("{amap} résilie votre souscription au contrat « {contract} »", $subjectValues)],
			SubscriptionLib::BY_AMAP_PRODUCT => [s("Produit changé"), s("{amap} change le produit de votre souscription au contrat « {contract} »", $subjectValues)],
			SubscriptionLib::BY_AMAP_PAYMENT => [s("Règlement changé"), s("{amap} change le règlement de votre souscription au contrat « {contract} »", $subjectValues)]
		};

		$reason = s("Vous recevez ce message parce que vous avez souscrit à ce contrat.");

		return self::getSubscriptionByAmapMail($eStructureAmap, $title, $subject, $before, self::getSubscriptionByAmapFacts($eSubscription, $gesture), $reason);

	}

	/**
	 * Ce que le geste a changé : la dernière distribution prise et le motif d'une résiliation, l'avant
	 * et l'après d'une formule ou d'un règlement.
	 */
	protected static function getSubscriptionByAmapFacts(Subscription $eSubscription, string $gesture): array {

		$eSubscriptionBefore = $eSubscription['eSubscriptionBefore'];

		return match($gesture) {
			// Une souscription résiliée avant sa première distribution finit la veille de son début
			// (`Subscription::getEndAtEmpty()`) : cette date n'est pas une distribution prise.
			SubscriptionLib::BY_AMAP_CANCEL => array_merge(
				[[s("Dernière distribution prise"), $eSubscription['endAt'] < $eSubscription['startAt'] ? s("Aucune") : \util\DateUi::numeric($eSubscription['endAt'], \util\DateUi::DATE)]],
				$eSubscription['canceledReason'] === NULL ? [] : [[s("Motif"), encode($eSubscription['canceledReason'])]]
			),
			SubscriptionLib::BY_AMAP_PRODUCT => [
				[s("Avant"), SubscriptionUi::getFormula($eSubscriptionBefore)],
				[s("Désormais"), SubscriptionUi::getFormula($eSubscription)]
			],
			SubscriptionLib::BY_AMAP_PAYMENT => [
				[s("Avant"), mb_ucfirst(SubscriptionUi::getPaymentModeLabel(...$eSubscriptionBefore['payment']))],
				[s("Désormais"), mb_ucfirst(SubscriptionUi::getPaymentModeLabel(...$eSubscription['payment']))]
			]
		};

	}

	protected static function getSubscriptionByAmapMail(\structure\Structure $eStructureAmap, string $title, string $subject, string $before, array $facts, string $reason): array {

		$text = \main\MailStructureUi::toText($before)."\n\n";
		$text .= \main\MailStructureUi::getItemsText($facts)."\n";
		$text .= \main\MailStructureUi::toText($reason);

		$rows = self::getTitle($title);
		$rows .= \main\MailStructureUi::getText(nl2br($before));
		$rows .= \main\MailStructureUi::getItems($facts);

		return \main\MailStructureUi::formatRows($eStructureAmap, $subject, $text, $rows, after: $reason);

	}

	/**
	 * L'adhérent que le bureau retire de l'AMAP, quand le bureau le prévient, au nom de l'AMAP : son
	 * adhésion, ce que devient chacune de ses souscriptions et chaque permanence libérée, sur ce que
	 * `CustomerLib::prepareRetire()` a posé et que le retrait a construit.
	 */
	public static function getCustomerRetiredMail(\structure\Structure $eStructureAmap, \selling\Customer $eCustomer): array {

		$before = s("Bonjour,")."\n\n".s("Le bureau de {amap} vous a sorti de l'AMAP le {date}.", [
			'amap' => encode($eStructureAmap['name']),
			'date' => \util\DateUi::numeric(\Clock::date())
		]);

		if($eCustomer['eMembershipCurrent']->notEmpty()) {
			$before .= ' '.s("Votre adhésion se termine ce jour.");
		}

		$facts = [];

		foreach($eCustomer['cSubscriptionRunning'] as $eSubscription) {

			$eSubscriptionRequest = $eSubscription['eSubscriptionRequestCancel'];

			$facts[] = [encode($eSubscription['contract']['name']), match($eSubscription['leave']) {
				CustomerLib::LEAVE_KEEP => $eSubscriptionRequest['eDistributionLast']->empty()
					? s("votre souscription continue")
					: s("votre souscription continue jusqu'au {value}", \util\DateUi::numeric($eSubscriptionRequest['eDistributionLast']['shopDate']['deliveryDate'])),
				CustomerLib::LEAVE_CANCEL => s("le bureau demande à {producer} de l'annuler à partir du {date}, et vous recevrez sa réponse", [
					'date' => SubscriptionRequestUi::getDistributionDate($eSubscriptionRequest['distribution']),
					'producer' => encode($eSubscription['contract']['producer']['producer']['name'])
				])
			}];

		}

		foreach($eCustomer['cVolunteerUpcoming'] as $eVolunteer) {
			$facts[] = [s("Permanence du {value}", \util\DateUi::numeric($eVolunteer['deliveryDate'])), s("libérée")];
		}

		$title = s("Vous ne faites plus partie de {value}", encode($eStructureAmap['name']));
		$reason = s("Vous recevez ce message parce que vous adhériez à l'AMAP.");

		$text = \main\MailStructureUi::toText($before)."\n\n";

		if($facts !== []) {
			$text .= \main\MailStructureUi::getItemsText($facts)."\n";
		}

		$text .= \main\MailStructureUi::toText($reason);

		$rows = self::getTitle($title);
		$rows .= \main\MailStructureUi::getText(nl2br($before));

		if($facts !== []) {
			$rows .= \main\MailStructureUi::getItems($facts);
		}

		return \main\MailStructureUi::formatRows($eStructureAmap, $title, $text, $rows, after: $reason);

	}

	/**
	 * L'adhérent que le bureau désigne référent, au nom de l'AMAP : un seul e-mail pour les producteurs
	 * d'un même envoi (`ReferentLib::notifyCreated()`). Les formes sont sans genre, objet compris
	 * (arbitrage du 23/11) : `user.sex` est facultatif, le texte ne peut pas s'accorder sur lui.
	 *
	 * @param array $producers Les noms des producteurs, bruts, dans l'ordre de leur désignation.
	 */
	public static function getReferentCreatedMail(\structure\Structure $eStructureAmap, array $producers): array {

		$count = count($producers);

		$names = AlertUi::getList(array_map(encode(...), $producers));

		$title = p("{amap} vous confie le suivi de {producer}", "{amap} vous confie le suivi de {value} producteurs", $count, ['amap' => encode($eStructureAmap['name']), 'producer' => encode($producers[0])]);

		// L'objet n'est pas du HTML : les noms y passent tels quels, comme dans `getProducerLeftMail()`.
		$subject = p("{amap} vous confie le suivi de {producer}", "{amap} vous confie le suivi de {value} producteurs", $count, ['amap' => $eStructureAmap['name'], 'producer' => $producers[0]]);

		// Le titre nomme un producteur seul, et ne donne que le nombre à partir de deux : la phrase ne nomme
		// les producteurs que dans le second cas, pour ne pas redire le titre.
		$before = s("Bonjour,")."\n\n".p("Vous pouvez désormais ouvrir ses contrats et y inscrire les adhérents.", "Vous suivez désormais {producers}, et pouvez ouvrir leurs contrats et y inscrire les adhérents.", $count, ['producers' => $names]);

		$url = \Lime::getUrl().\structure\StructureUi::urlAmapProducers($eStructureAmap);

		$buttonLabel = s("Voir mes producteurs");
		$reason = s("Vous recevez ce message parce que vous adhérez à l'AMAP.");

		// La version texte, que `formatRows()` écrit sans titre, le prend en tête pour rester lisible seule.
		$text = \main\MailStructureUi::toText($title)."\n\n";
		$text .= \main\MailStructureUi::toText($before)."\n\n";
		$text .= $buttonLabel."\n".$url."\n\n";
		$text .= \main\MailStructureUi::toText($reason);

		$rows = self::getTitle($title);
		$rows .= \main\MailStructureUi::getText(nl2br($before));
		$rows .= \main\MailStructureUi::getAction($buttonLabel, $url);

		return \main\MailStructureUi::formatRows($eStructureAmap, $subject, $text, $rows, after: $reason);

	}

	/**
	 * L'accord à l'adhérent. La nouvelle formule ne court qu'une fois signée (arbitrage du 11/10,
	 * H3), et la phrase le dit : jusque-là, rien ne change à ce qu'il reçoit.
	 */
	public static function getSubscriptionRequestAcceptedMail(SubscriptionRequest $eSubscriptionRequest): array {

		$eSubscription = $eSubscriptionRequest['subscription'];
		$eStructureProducer = $eSubscription['contract']['producer']['producer'];

		$before = s("Bonjour,")."\n\n".s("{producer} a accepté votre demande de changement de produit sur le contrat « {contract} ». Votre produit actuel reste le vôtre jusqu'à ce que vous signiez le nouveau.", [
			'producer' => encode($eStructureProducer['name']),
			'contract' => encode($eSubscription['contract']['name'])
		]);

		$title = s("Votre changement de produit est accepté");
		$subject = s("Votre changement de produit pour « {value} » est accepté", $eSubscription['contract']['name']);

		return self::getSubscriptionRequestAnswerMail($eSubscriptionRequest, $title, $subject, $before, self::getSubscriptionRequestFacts($eSubscriptionRequest), s("Vous recevez ce message parce que vous avez demandé à changer de produit."));

	}

	/**
	 * Le refus à l'adhérent, avec le mot du producteur, que le refus exige.
	 */
	public static function getSubscriptionRequestRefusedMail(SubscriptionRequest $eSubscriptionRequest): array {

		$eSubscription = $eSubscriptionRequest['subscription'];
		$eStructureProducer = $eSubscription['contract']['producer']['producer'];

		$before = s("Bonjour,")."\n\n".s("{producer} a refusé votre demande de changement pour le produit {product} sur le contrat « {contract} ». Votre souscription ne change pas.", [
			'producer' => encode($eStructureProducer['name']),
			'product' => encode($eSubscriptionRequest['product']['name']),
			'contract' => encode($eSubscription['contract']['name'])
		]);

		$facts = [[s("Le mot de {value}", encode($eStructureProducer['name'])), \util\TextUi::multiline($eSubscriptionRequest['refusedReason'])]];

		$title = s("Votre changement de produit est refusé");
		$subject = s("Votre changement de produit pour « {value} » est refusé", $eSubscription['contract']['name']);

		return self::getSubscriptionRequestAnswerMail($eSubscriptionRequest, $title, $subject, $before, $facts, s("Vous recevez ce message parce que vous avez demandé à changer de produit."));

	}

	/**
	 * Le gabarit commun aux réponses à l'adhérent : la structure productrice lui parle, et la réponse
	 * à l'e-mail va au producteur (`SubscriptionRequestLib::notifyAnswered()`). `$reason` est la phrase
	 * de pied, qui dit ce qu'il avait demandé.
	 */
	protected static function getSubscriptionRequestAnswerMail(SubscriptionRequest $eSubscriptionRequest, string $title, string $subject, string $before, array $facts, string $reason): array {

		$eStructureProducer = $eSubscriptionRequest['subscription']['contract']['producer']['producer'];

		$text = \main\MailStructureUi::toText($before)."\n\n";
		$text .= \main\MailStructureUi::getItemsText($facts)."\n";
		$text .= \main\MailStructureUi::toText($reason);

		$rows = self::getTitle($title);
		$rows .= \main\MailStructureUi::getText(nl2br($before));
		$rows .= \main\MailStructureUi::getItems($facts);

		return \main\MailStructureUi::formatRows($eStructureProducer, $subject, $text, $rows, after: $reason);

	}

	/**
	 * Ce que la demande change, en paires comme `getSubscriptionFacts()` : la formule, la date d'où la
	 * nouvelle part, et la saison. Les chiffres sont ceux de `SubscriptionRequestLib::prepareChange()`,
	 * les mêmes que la carte du producteur ; une formule que le contrat ne propose plus n'a plus de
	 * saison à dire.
	 */
	protected static function getSubscriptionRequestFacts(SubscriptionRequest $eSubscriptionRequest): array {

		$eDistribution = ($eSubscriptionRequest['status'] === SubscriptionRequest::ACCEPTED or $eSubscriptionRequest['eDistributionFirst']->empty())
			? $eSubscriptionRequest['distribution']
			: $eSubscriptionRequest['eDistributionFirst'];

		$facts = [
			[s("Produit actuel"), encode($eSubscriptionRequest['subscription']['product']['name'])],
			[s("Nouveau produit"), encode($eSubscriptionRequest['product']['name'])],
			[s("À partir du"), SubscriptionRequestUi::getDistributionDate($eDistribution)]
		];

		$productId = $eSubscriptionRequest['product']['id'];

		if($eSubscriptionRequest['cContractProductOffered']->offsetExists($productId)) {
			$facts[] = [s("Nouveau montant du contrat"), \util\TextUi::money($eSubscriptionRequest['changes'][$productId]['amountSeason'])];
		}

		return $facts;

	}

	/**
	 * Les chiffres de la souscription tels que sa fiche les montre, en paires pour
	 * `StructureUi::getItems()` comme ceux des permanences (`getFacts()`). Le compte est celui des
	 * paniers payés, comme la ligne « Montant » du document d'engagement : en report, le panier d'une
	 * absence sort des distributions retenues et reste payé.
	 *
	 * Une commande par date n'a ni formule ni prix de la distribution : chaque date commandée a sa
	 * ligne, la date en libellé et ses produits en valeur, puisque c'est ce que l'adhérent a signé
	 * (`SubscriptionLib::getForMail()` pose les dates).
	 */
	protected static function getSubscriptionFacts(Subscription $eSubscription): array {

		if($eSubscription['contract']['profile'] === Contract::ORDER_BY_DATE) {

			$facts = [];

			foreach($eSubscription['cSubscriptionDistribution'] as $eSubscriptionDistribution) {
				$facts[] = [DistributionUi::getDistributionTitle($eSubscriptionDistribution['distribution']), SubscriptionUi::getOrderedProducts($eSubscriptionDistribution['cSubscriptionDistributionProduct'])];
			}

			$facts[] = [s("Point de retrait"), encode($eSubscription['shopPoint']['name'])];
			$facts[] = [s("Distributions commandées"), (string)$eSubscription['billedDistributions']];
			$facts[] = [s("Montant du contrat"), \util\TextUi::money($eSubscription['amountShown'])];

			return $facts;

		}

		return [
			[s("Produit"), SubscriptionUi::getFormula($eSubscription)],
			[s("Point de retrait"), encode($eSubscription['shopPoint']['name'])],
			[s("Distributions"), (string)$eSubscription['billedDistributions']],
			[s("Prix de la distribution"), \util\TextUi::money($eSubscription['amountDistributionShown'])],
			[s("Montant du contrat"), \util\TextUi::money($eSubscription['amountShown'])]
		];

	}

	/**
	 * Le titre en tête de corps, que la maquette pose sur les deux courriels du collectif et que
	 * `\main\MailStructureUi` n'a pas de brique pour rendre.
	 *
	 * Le `font-family` est reposé sur le `<b>` alors que la rangée le porte déjà : Outlook Windows
	 * rend par Word, qui ne l'hérite pas sur un élément qui change de taille.
	 */
	protected static function getTitle(string $title): string {

		return \main\MailStructureUi::getText('<b style="font-family: '.\main\MailStructureUi::FONT.'; font-size: 20px; line-height: 28px;">'.$title.'</b>');

	}

	/**
	 * « jeudi 24 septembre », la date telle que les trois corps la nomment au fil de la phrase, avec
	 * l'année quand elle n'est pas celle en cours.
	 */
	protected static function getDate(Distribution $eDistribution): string {

		return lcfirst(DistributionUi::getDistributionTitle($eDistribution));

	}

	/**
	 * Le bloc de faits, que les deux gabarits rendent en deux colonnes **en HTML** : c'est la
	 * construction graphique qui porte le lien entre un libellé et sa valeur, à la place d'une
	 * tournure « x : y ». Le rendu texte des deux, lui, écrit « Distribution : jeudi 24 septembre »,
	 * et c'est la forme du cadriciel, partagée par tout le produit.
	 *
	 * Les paires sont la forme de `StructureUi::getItems()`, deux postes pouvant porter le même
	 * libellé ; `SoftwareAiUi::format()` attend les siennes indexées par libellé, d'où l'
	 * `array_column()` de l'alerte.
	 *
	 * La ligne « Créneau » disparaît quand ni la distribution ni son point de retrait n'en posent un,
	 * plutôt que de s'afficher vide.
	 *
	 * Un poste d'une date de plusieurs points dit où il se tient (`ePoint`, `DutyLib::fillPoint()`), et
	 * le créneau est alors celui de ce point : l'amplitude de la date donnerait à l'inscrit l'heure où
	 * ouvre un autre point.
	 */
	protected static function getFacts(Distribution $eDistribution, Duty $eDuty = new Duty()): array {

		$facts = [[s("Distribution"), self::getDate($eDistribution)]];

		if($eDuty->notEmpty() and $eDuty['ePoint']->notEmpty()) {
			$facts[] = [s("Point de retrait"), DistributionUi::getPointLine($eDuty['ePoint'])];
			$slot = DistributionUi::getPointSlotValue($eDistribution, $eDuty['ePoint']);
		} else {
			$slot = DistributionUi::getSlotValue($eDistribution);
		}

		if($slot !== NULL) {
			$facts[] = [s("Créneau"), $slot];
		}

		if($eDuty->notEmpty()) {
			$facts[] = [s("Poste"), encode($eDuty['name'])];
		}

		return $facts;

	}

	/**
	 * L'e-mail de la distribution, à un adhérent qui y retire un panier ou une commande, ou qui peut
	 * encore y commander (`RemindLib::remindDistribution()`). Un seul e-mail par adhérent et par
	 * distribution, tous producteurs confondus : il dit ce que la carte de la date de son espace montre,
	 * et son bouton y mène.
	 *
	 * Le pied porte un seul lien, qui arrête l'e-mail pour la fiche dans cette AMAP (`RemindStop`) :
	 * l'e-mail n'appartient à aucune souscription.
	 */
	public static function getDistributionRemindMail(Distribution $eDistributionHome, \mail\Customize $eCustomize): array {

		$eDistributionHome->expects(['eConfiguration', 'stopKey']);

		$eStructureAmap = $eDistributionHome['eConfiguration']['amap'];

		$reason = s("{value} vous envoie cet e-mail avant chaque distribution où un panier vous attend, ou où vous pouvez encore commander.", encode($eStructureAmap['name']));

		$links = [[s("Ne plus recevoir cet e-mail"), \Lime::getUrl().RemindUi::urlUnsubscribe($eStructureAmap, $eDistributionHome['stopKey'])]];

		return self::getCustomizedRemindMail(Configuration::CUSTOMIZE_REMIND_DISTRIBUTION, $eDistributionHome, $eCustomize, ...self::getRemindFooter($reason, $links));

	}

	/**
	 * Le texte de l'e-mail de la distribution, sur la carte rangée par `RemindLib::groupHomeByProducer()` :
	 * le point de retrait et son créneau, puis un tableau par producteur, et le bouton vers la carte.
	 *
	 * Le bloc `content` porte les faits avec les tableaux : un adhérent qui retire à deux points le même
	 * jour lit chaque point en tête de sa partie, ce qu'un bloc de faits à part ne saurait pas placer.
	 */
	protected static function getDistributionParts(Distribution $eDistributionHome): array {

		$eDistributionHome->expects(['eConfiguration', 'eCustomer', 'cPointHome', 'cProducerOther']);

		$eStructureAmap = $eDistributionHome['eConfiguration']['amap'];

		$content = '';
		$contentText = [];

		foreach($eDistributionHome['cPointHome'] as $ePoint) {

			$facts = [[s("Point de retrait"), DistributionUi::getPointLine($ePoint)]];

			$slot = DistributionUi::getPointSlotValue($eDistributionHome, $ePoint);

			if($slot !== NULL) {
				$facts[] = [s("Créneau"), $slot];
			}

			$content .= \main\MailStructureUi::getItems($facts);
			$contentText[] = implode("\n", \main\MailStructureUi::getItemsLines($facts));

			foreach($ePoint['cProducerHome'] as $eProducer) {

				[$items, $lines] = self::getDistributionProducer($eStructureAmap, $eProducer);

				// Une commande par date dont plus aucun produit ne reste ce jour-là n'apporte aucune rangée.
				if($items === []) {
					continue;
				}

				$name = $eProducer['producer']['name'];

				$content .= \main\MailStructureUi::getItems($items, encode($name));
				$contentText[] = mb_strtoupper($name)."\n".implode("\n", $lines);

			}

		}

		if($eDistributionHome['cProducerOther']->notEmpty()) {

			$producers = SubscriptionPaymentUi::getList($eDistributionHome['cProducerOther']->makeArray(fn(Producer $eProducer) => encode($eProducer['producer']['name'])));

			$sentence = p("{value} livre aussi à cette distribution.", "{value} livrent aussi à cette distribution.", $eDistributionHome['cProducerOther']->count(), ['value' => $producers]);

			$content .= \main\MailStructureUi::getText(self::getDistributionNote($sentence));
			$contentText[] = \main\MailStructureUi::toText($sentence);

		}

		$buttonLabel = s("Voir ma distribution");
		$buttonUrl = \Lime::getUrl().HomeUi::urlDistribution($eStructureAmap, $eDistributionHome['shopDate']['deliveryDate']);

		return [
			[
				'customer' => self::getCustomerHello($eDistributionHome['eCustomer']),
				'structure' => encode($eStructureAmap['name']),
				'date' => self::getDate($eDistributionHome),
				'content' => encode(implode("\n\n", $contentText)),
				'link' => encode($buttonLabel."\n".$buttonUrl)
			],
			[
				'content' => $content,
				'link' => \main\MailStructureUi::getAction($buttonLabel, $buttonUrl)
			]
		];

	}

	/**
	 * Le tableau d'un producteur : une rangée par produit, sa quantité à droite, puis ses commandes
	 * encore ouvertes, puis ce qui lui est à régler ce jour. Un panier qui ne se retire pas dit son état
	 * en première ligne grise sous son nom, la colonne de droite ne portant que des quantités (décidé
	 * le 2026-11-12) : un e-mail ne sait pas dans quelle largeur il s'ouvre.
	 *
	 * @return array{0: list<array{0: string, 1: string}>, 1: list<string>} les rangées en HTML, puis en texte
	 */
	protected static function getDistributionProducer(\structure\Structure $eStructureAmap, Producer $eProducer): array {

		$items = [];
		$lines = [];
		$dues = [];

		foreach($eProducer['cSubscriptionDistribution'] as $eSubscriptionDistribution) {

			$eSubscription = $eSubscriptionDistribution['subscription'];
			$eContract = $eSubscription['contract'];

			$notes = [];

			if($eProducer['severalContracts']) {
				$notes[] = encode($eContract['name']);
			}

			if($eSubscription['eCustomerHolder']->notEmpty()) {
				$notes[] = s("Souscription de {value}", encode($eSubscription['eCustomerHolder']->getName()));
			}

			// Une commande par date retirée du contrat se nomme par son contrat, qui ne se répète pas dessous.
			if($eSubscriptionDistribution['withdrawn']) {

				$state = s("déduit, {value} de moins", \util\TextUi::money($eSubscriptionDistribution['amountWithdrawn']));

				[$items[], $lines[]] = match($eContract['profile']) {
					Contract::SEASON_BASKET => self::getDistributionRow(encode($eSubscription['product']['name']), $state, NULL, $notes, NULL),
					Contract::ORDER_BY_DATE => self::getDistributionRow(encode($eContract['name']), $state, NULL, array_slice($notes, $eProducer['severalContracts'] ? 1 : 0), NULL)
				};

				continue;

			}

			if($eContract['profile'] === Contract::ORDER_BY_DATE) {

				foreach($eSubscriptionDistribution['cSubscriptionDistributionProduct'] as $eSubscriptionDistributionProduct) {
					[$items[], $lines[]] = self::getDistributionRow(encode($eSubscriptionDistributionProduct['product']['name']), NULL, $eSubscriptionDistributionProduct['number'], $notes, NULL);
				}

				continue;

			}

			foreach($eSubscriptionDistribution['cSubscriptionDistributionHosted'] as $eSubscriptionDistributionHosted) {
				$arguments = ['value' => \util\TextUi::number($eSubscriptionDistributionHosted['quantity'], NULL), 'date' => lcfirst(DistributionUi::getDistributionTitle($eSubscriptionDistributionHosted['distribution']))];
				$notes[] = $eSubscriptionDistributionHosted['advanced']
					? p("dont {value} avancé du {date}", "dont {value} avancés du {date}", $eSubscriptionDistributionHosted['quantity'], $arguments)
					: p("dont {value} reporté du {date}", "dont {value} reportés du {date}", $eSubscriptionDistributionHosted['quantity'], $arguments);
			}

			[$items[], $lines[]] = self::getDistributionRow(
				encode($eSubscription['product']['name']),
				$eSubscriptionDistribution['served'] ? NULL : HomeUi::getDistributionAbsence($eSubscriptionDistribution),
				$eSubscriptionDistribution['quantity'],
				$notes,
				DistributionContentUi::getMemberContent($eSubscriptionDistribution)
			);

			if($eSubscriptionDistribution['eSaleDue']->notEmpty()) {
				$dues[] = \util\TextUi::money($eSubscriptionDistribution['eSaleDue']['priceIncludingVat']);
			}

		}

		foreach($eProducer['cSubscriptionOrder'] as $eSubscription) {

			$sentence = s("Vous n'avez rien commandé pour cette date. Vous pouvez commander jusqu'au {date} à {hour}.", [
				'date' => DistributionUi::getDayInSentence($eSubscription['orderUntil']),
				'hour' => substr($eSubscription['orderUntil'], 11, 5)
			]);

			$url = \Lime::getUrl().SubscriptionUi::urlSubscription($eStructureAmap, $eSubscription).'#'.SubscriptionUi::ANCHOR_ORDER;
			$contract = encode($eSubscription['contract']['name']);

			// Aucune rangée d'un e-mail ne se clique, le lien se lit donc en clair, et sous la phrase :
			// à droite, il ne lui laisserait que la largeur qu'un mot lui abandonne.
			$items[] = [$contract.'<br/>'.self::getDistributionSmall($sentence).'<br/><b>'.\main\MailStructureUi::linkTag($url).s("Commander").'</a></b>', ''];
			$lines[] = \main\MailStructureUi::toText($contract)."\n".$sentence."\n".s("Commander")."\n".$url;

		}

		foreach($dues as $due) {
			$items[] = [s("À régler ce jour"), $due];
			$lines[] = implode("\n", \main\MailStructureUi::getItemsLines([[s("À régler ce jour"), $due]]));
		}

		return [$items, $lines];

	}

	/**
	 * Une rangée de produit : son nom, puis en gris son état et ses notes, puis le contenu annoncé. En
	 * texte, « produit × quantité » ou « produit, état » sur une ligne, le reste dessous.
	 *
	 * @param string $name le nom, déjà échappé
	 * @param list<string> $notes les lignes grises, déjà échappées
	 * @return array{0: array{0: string, 1: string}, 1: string} la rangée en HTML, puis en texte
	 */
	protected static function getDistributionRow(string $name, ?string $state, ?float $quantity, array $notes, ?string $content): array {

		$notesShown = ($state === NULL) ? $notes : [$state, ...$notes];

		$left = $name;

		if($notesShown !== []) {
			$left .= '<br/>'.self::getDistributionNote(implode('<br/>', $notesShown));
		}

		if($content !== NULL) {
			$left .= '<br/>'.self::getDistributionSmall(\util\TextUi::multiline($content));
		}

		$right = ($state === NULL) ? '×&nbsp;'.\util\TextUi::number($quantity, NULL) : '';

		$text = $name.(($state === NULL) ? ' '.$right : ', '.$state);

		foreach($notes as $note) {
			$text .= "\n".$note;
		}

		if($content !== NULL) {
			$text .= "\n".encode($content);
		}

		return [[$left, $right], \main\MailStructureUi::toText($text)];

	}

	/** La ligne grise d'une rangée, du gris des libellés du tableau (`MailBlockUi::getItemsTable()`). */
	protected static function getDistributionNote(string $html): string {
		return '<span style="font-size: 13px; line-height: 19px; color: #7b908c; font-weight: normal;">'.$html.'</span>';
	}

	protected static function getDistributionSmall(string $html): string {
		return '<span style="font-size: 13px; line-height: 19px;">'.$html.'</span>';
	}

	/**
	 * L'annulation d'une livraison par le producteur (G9-21, H9), au nom du collectif comme le contenu
	 * du panier : à chaque adhérent prévenu, et en copie au bureau quand `$eCustomer` est vide. Le mot
	 * du producteur, s'il en a laissé un, vient tel qu'il l'a écrit.
	 *
	 * La déduction ne se dit que s'il en reste une (`$deducted`) : les paniers reportés sur la date qui
	 * partent à la suivante de leur contrat (`$cSubscriptionDistributionMoved`, G11-05) se disent à
	 * l'adhérent un par un avec leur nouvelle date, et se comptent au bureau.
	 */
	public static function getDeliveryCanceledMail(\structure\Structure $eStructureAmap, \structure\Structure $eStructureProducer, DistributionHolder $eDistributionHolder, bool $deducted, \Collection $cSubscriptionDistributionMoved, \selling\Customer $eCustomer = new \selling\Customer()): array {

		$eDistribution = $eDistributionHolder['distribution'];
		$producer = encode($eStructureProducer['name']);
		$forBureau = $eCustomer->empty();

		$date = self::getDate($eDistribution);

		$title = s("{producer} ne livre pas le {date}", ['producer' => $producer, 'date' => $date]);

		$consequences = [];

		if($deducted) {

			if($forBureau === FALSE) {
				$consequences[] = s("Le montant de votre contrat ne compte plus cette distribution.");
			} else if($cSubscriptionDistributionMoved->notEmpty()) {
				$consequences[] = s("Le montant des contrats ne compte plus les autres livraisons de ce jour.");
			} else {
				$consequences[] = s("Le montant des contrats ne compte plus les livraisons de ce jour.");
			}

		}

		if($forBureau) {

			if($cSubscriptionDistributionMoved->notEmpty()) {
				$consequences[] = p("La livraison reportée sur cette date passe à la distribution suivante de son contrat.", "Les {value} livraisons reportées sur cette date passent à la distribution suivante de leur contrat.", $cSubscriptionDistributionMoved->count());
			}

		} else {

			foreach($cSubscriptionDistributionMoved as $eSubscriptionDistribution) {
				$consequences[] = s("Votre panier du {from}, reporté sur cette date, passe au {date}.", [
					'from' => self::getDate($eSubscriptionDistribution['distribution']),
					'date' => self::getDate($eSubscriptionDistribution['eDistributionNext'])
				]);
			}

		}

		if($forBureau or $eCustomer['firstName'] === NULL) {
			$hello = s("Bonjour,");
		} else {
			$hello = s("Bonjour {value},", encode($eCustomer['firstName']));
		}

		$before = $hello."\n\n".s("{producer} ne livre pas à la distribution du {date}.", ['producer' => $producer, 'date' => $date])."\n".implode("\n", $consequences);

		$text = \main\MailStructureUi::toText($before)."\n\n";

		$rows = self::getTitle($title);
		$rows .= \main\MailStructureUi::getText(nl2br($before));

		if($eDistributionHolder['message'] !== NULL) {

			$label = s("Le mot de {value}", $producer);
			$message = \util\TextUi::multiline($eDistributionHolder['message']);

			$rows .= \main\MailStructureUi::getPanel($label, $message);
			$text .= \main\MailStructureUi::toText($label)."\n".\main\MailStructureUi::toText($message)."\n\n";

		}

		if($forBureau) {
			$reason = s("Vous recevez ce message parce que vous gérez {value}.", encode($eStructureAmap['name']));
		} else {

			// Le bouton mène là où le panier sera : la date où part le seul panier qui reste, la date
			// annulée sinon.
			if($deducted === FALSE and $cSubscriptionDistributionMoved->notEmpty()) {
				$eDistributionButton = $cSubscriptionDistributionMoved->first()['eDistributionNext'];
			} else {
				$eDistributionButton = $eDistribution;
			}

			$buttonLabel = s("Voir ma distribution");
			$buttonUrl = \Lime::getUrl().HomeUi::urlDistribution($eStructureAmap, $eDistributionButton['shopDate']['deliveryDate']);

			$rows .= \main\MailStructureUi::getAction($buttonLabel, $buttonUrl);
			$text .= $buttonLabel."\n".$buttonUrl."\n\n";

			$reason = s("Vous recevez ce message comme adhérent d'un contrat de {value}.", $producer);

		}

		$text .= \main\MailStructureUi::toText($reason);

		return \main\MailStructureUi::formatRows($eStructureAmap, $title, $text, $rows, after: $reason);

	}

	/**
	 * Le report d'une livraison (`DistributionHolderLib::postponeDelivery()`), au nom du collectif comme
	 * le contenu du panier : à chaque adhérent prévenu, et en copie au bureau quand `$eCustomer` est
	 * vide, ce que seul le report du producteur envoie. `$by` dit qui reporte, le producteur
	 * (`producer`) ou le bureau (`amap`) : la phrase le nomme, et le mot facultatif est signé de lui.
	 */
	public static function getDeliveryPostponedMail(\structure\Structure $eStructureAmap, \structure\Structure $eStructureProducer, DistributionHolder $eDistributionHolder, Distribution $eDistributionHost, string $by, \selling\Customer $eCustomer = new \selling\Customer()): array {

		$values = [
			'amap' => encode($eStructureAmap['name']),
			'producer' => encode($eStructureProducer['name']),
			'date' => self::getDate($eDistributionHolder['distribution']),
			'host' => self::getDate($eDistributionHost)
		];

		$forBureau = $eCustomer->empty();

		if($forBureau or $eCustomer['firstName'] === NULL) {
			$hello = s("Bonjour,");
		} else {
			$hello = s("Bonjour {value},", encode($eCustomer['firstName']));
		}

		// Le bureau compte en livraisons du producteur, l'adhérent en paniers (décidé le 2026-12-08).
		if($forBureau) {
			$title = s("Livraison de {producer} reportée au {host}", $values);
			$gesture = match($by) {
				'producer' => s("{producer} reporte sa livraison du {date} à la distribution du {host}.", $values),
				'amap' => s("{amap} reporte la livraison de {producer} du {date} à la distribution du {host}.", $values)
			};
		} else {
			$title = s("Panier de {producer} reporté au {host}", $values);
			$gesture = match($by) {
				'producer' => s("{producer} reporte votre panier du {date} au {host}.", $values),
				'amap' => s("{amap} reporte votre panier de {producer} du {date} au {host}.", $values)
			};
		}

		$consequence = $forBureau
			? s("Les adhérents reçoivent ce jour-là les paniers des deux dates, et le montant de leur souscription ne change pas.")
			: s("Vous recevez ce jour-là vos paniers des deux dates, et le montant de votre souscription ne change pas.");

		$before = $hello."\n\n".$gesture."\n".$consequence;

		$text = \main\MailStructureUi::toText($before)."\n\n";

		$rows = self::getTitle($title);
		$rows .= \main\MailStructureUi::getText(nl2br($before));

		[$rows, $text] = self::addPostponedMessage($rows, $text, $eDistributionHolder, ($by === 'producer') ? $values['producer'] : $values['amap']);

		if($forBureau) {
			$reason = s("Vous recevez ce message parce que vous gérez {value}.", $values['amap']);
		} else {

			$buttonLabel = s("Voir ma distribution");
			$buttonUrl = \Lime::getUrl().HomeUi::urlDistribution($eStructureAmap, $eDistributionHost['shopDate']['deliveryDate']);

			$rows .= \main\MailStructureUi::getAction($buttonLabel, $buttonUrl);
			$text .= $buttonLabel."\n".$buttonUrl."\n\n";

			$reason = s("Vous recevez ce message comme adhérent d'un contrat de {value}.", $values['producer']);

		}

		$text .= \main\MailStructureUi::toText($reason);

		return \main\MailStructureUi::formatRows($eStructureAmap, $title, $text, $rows, after: $reason);

	}

	/**
	 * Le report d'une livraison par le bureau, au producteur dont la livraison change de jour : ses
	 * paniers passent à la date d'accueil, et ses ventes déjà créées (`sales`, compté par
	 * `DistributionHolderLib::fillPostpone()` avant le geste) sont annulées.
	 */
	public static function getDeliveryPostponedProducerMail(\structure\Structure $eStructureAmap, DistributionHolder $eDistributionHolder, Distribution $eDistributionHost): array {

		$eProducer = $eDistributionHolder['producer'];

		$values = [
			'amap' => encode($eStructureAmap['name']),
			'date' => self::getDate($eDistributionHolder['distribution']),
			'host' => self::getDate($eDistributionHost)
		];

		$title = s("{amap} reporte votre livraison du {date}", $values);

		$consequences = [s("Les paniers des deux dates sont à livrer le {host}.", $values)];

		if($eDistributionHolder['sales'] > 0) {
			$consequences[] = s("Les ventes du {date} sont annulées et leurs paniers passent aux ventes du {host}.", $values);
		}

		$before = s("Bonjour,")."\n\n".s("{amap} reporte votre livraison du {date} à la distribution du {host}.", $values)."\n".implode("\n", $consequences);

		$text = \main\MailStructureUi::toText($before)."\n\n";

		$rows = self::getTitle($title);
		$rows .= \main\MailStructureUi::getText(nl2br($before));

		[$rows, $text] = self::addPostponedMessage($rows, $text, $eDistributionHolder, $values['amap']);

		$buttonLabel = s("Voir mes distributions");
		$buttonUrl = \Lime::getUrl().ListUi::urlAmap($eProducer['producer'], $eProducer);

		$rows .= \main\MailStructureUi::getAction($buttonLabel, $buttonUrl);
		$text .= $buttonLabel."\n".$buttonUrl."\n\n";

		$reason = s("Vous recevez ce message parce que vous livrez des contrats de {value}.", $values['amap']);

		$text .= \main\MailStructureUi::toText($reason);

		return \main\MailStructureUi::formatRows($eStructureAmap, $title, $text, $rows, after: $reason);

	}

	/** Le mot laissé avec le report, signé de celui qui reporte, tel qu'il l'a écrit. */
	protected static function addPostponedMessage(string $rows, string $text, DistributionHolder $eDistributionHolder, string $author): array {

		if($eDistributionHolder['message'] === NULL) {
			return [$rows, $text];
		}

		$label = s("Le mot de {value}", $author);
		$message = \util\TextUi::multiline($eDistributionHolder['message']);

		$rows .= \main\MailStructureUi::getPanel($label, $message);
		$text .= \main\MailStructureUi::toText($label)."\n".\main\MailStructureUi::toText($message)."\n\n";

		return [$rows, $text];

	}

	/**
	 * Le départ d'un producteur, au bureau, à l'adresse de l'AMAP (`ProducerLib::leave()`). Le titre dit le
	 * départ, le corps ce que le panneau de départ a pesé (`HeaderUi::leave()`), sans renommer le producteur.
	 * Une conséquence nulle n'est pas écrite, et un départ qui n'en a aucune le dit en une phrase.
	 *
	 * @param \Collection $cUserReferent Les référents qui n'ont plus de producteur à suivre
	 *  (`ReferentLib::getLastByProducer()`).
	 */
	public static function getProducerLeftMail(\structure\Structure $eStructureAmap, \structure\Structure $eStructureProducer, int $subscriptions, int $holds, ?string $holdsFrom, \Collection $cUserReferent): array {

		$title = s("{producer} ne fait plus partie de l'AMAP", ['producer' => encode($eStructureProducer['name'])]);

		// L'objet n'est pas du HTML : le nom y passe tel quel, comme dans `getDistributionCreatedMail()`. « ne fait plus
		// partie » est l'état que dit le lexique de l'AMAP.
		$subject = s("{producer} ne fait plus partie de l'AMAP", ['producer' => $eStructureProducer['name']]);

		$consequences = [];

		if($subscriptions > 0) {
			$consequences[] = p("{value} souscription en cours reste livrée jusqu'à sa fin.", "{value} souscriptions en cours restent livrées jusqu'à leur fin.", $subscriptions);
		}

		if($holds > 0) {
			// La ligne du panneau de retrait (`ProducerUi::archive()`) : l'e-mail s'adresse au bureau, comme lui.
			$consequences[] = p("Il ne livrera pas la distribution du {date}, où aucune souscription ne l'attend.", "Il ne livrera pas les {value} distributions où aucune souscription ne l'attend, à partir du {date}.", $holds, ['date' => \util\DateUi::numeric($holdsFrom)]);
		}

		if($cUserReferent->notEmpty()) {

			$users = [];

			// `User::getName()` rend le nom déjà échappé, et `toText()` le rend brut à la version texte.
			foreach($cUserReferent as $eUser) {
				$users[] = $eUser->getName();
			}

			$last = array_pop($users);

			$consequences[] = ($users === [])
				? s("{user} n'a plus de producteur à suivre.", ['user' => $last])
				: s("{list} et {last} n'ont plus de producteur à suivre.", ['list' => implode(', ', $users), 'last' => $last]);

		}

		if($consequences === []) {
			$consequences[] = s("Ce départ ne touche aucune souscription en cours ni aucune distribution à venir.");
		}

		$before = s("Bonjour,")."\n\n".implode("\n", $consequences);

		$reason = s("Vous recevez ce message parce que vous gérez {value}.", encode($eStructureAmap['name']));

		// Le corps ne redit pas le départ, que porte le titre : la version texte, que `formatRows()` écrit sans
		// titre, le prend donc en tête pour rester lisible seule.
		$text = \main\MailStructureUi::toText($title)."\n\n";
		$text .= \main\MailStructureUi::toText($before)."\n\n";
		$text .= \main\MailStructureUi::toText($reason);

		$rows = self::getTitle($title);
		$rows .= \main\MailStructureUi::getText(nl2br($before));

		return \main\MailStructureUi::formatRows($eStructureAmap, $subject, $text, $rows, after: $reason);

	}

	/**
	 * La demande du bureau, à la structure qui livre. Le bouton mène à l'onglet Paramétrage de l'AMAP, où elle
	 * répond : c'est une lecture, le courriel ne vaut pas accord. Les limites que le corps énonce sont celles
	 * du code, `Contract::canCompose()` et le filtre des produits aux particuliers.
	 */
	public static function getManageRequestedMail(\structure\Structure $eStructureAmap, \structure\Structure $eStructureProducer, string $url): array {

		$title = s("{amap} demande à gérer vos contrats en votre nom", ['amap' => encode($eStructureAmap['name'])]);
		$subject = s("{amap} demande à gérer vos contrats en votre nom", ['amap' => $eStructureAmap['name']]);

		$before = s("Bonjour,")."\n\n";
		$before .= s("{amap} vous demande de laisser son bureau et vos référents gérer vos contrats dans l'AMAP. Ils pourront y ajouter, modifier et retirer les produits que vous vendez aux particuliers. Ils ne pourront pas modifier ces produits, et ne verront ni vos autres ventes, ni vos factures, ni votre comptabilité.", ['amap' => encode($eStructureAmap['name'])])."\n\n";
		$before .= s("Vous acceptez ou refusez depuis l'onglet Paramétrage de l'AMAP. Vous pourrez y retirer votre accord à tout moment.");

		return self::getManageProducerMail($eStructureAmap, $eStructureProducer, $title, $subject, $before, s("Répondre à la demande"), $url);

	}

	/**
	 * L'information de la reprise, à la structure dont les référents composaient déjà les contrats : le bureau
	 * reçoit le même droit sans qu'elle l'ait demandé, et le courriel le lui dit avant qu'elle le découvre.
	 */
	public static function getManageTakenOverMail(\structure\Structure $eStructureAmap, \structure\Structure $eStructureProducer, string $url): array {

		$title = s("{amap} peut désormais gérer vos contrats en votre nom", ['amap' => encode($eStructureAmap['name'])]);
		$subject = s("{amap} peut désormais gérer vos contrats en votre nom", ['amap' => $eStructureAmap['name']]);

		$before = s("Bonjour,")."\n\n";
		$before .= s("Vous aviez laissé vos référents de {amap} gérer vos contrats. Le bureau de l'AMAP a désormais le même droit. Avec vos référents, il peut ajouter, modifier et retirer dans vos contrats les produits que vous vendez aux particuliers. Personne à l'AMAP ne peut modifier ces produits, ni voir vos autres ventes, vos factures ou votre comptabilité.", ['amap' => encode($eStructureAmap['name'])])."\n\n";
		$before .= s("Vous pouvez retirer cette autorisation à tout moment depuis l'onglet Paramétrage de l'AMAP. Les contrats déjà publiés vont alors à leur terme.");

		return self::getManageProducerMail($eStructureAmap, $eStructureProducer, $title, $subject, $before, s("Voir l'autorisation"), $url);

	}

	/**
	 * Le retrait de l'autorisation par le bureau, à la structure qui livre, qui n'en a pas fait le geste : le
	 * courriel nomme la personne du bureau. Le bouton mène à l'onglet Paramétrage, où la structure accorde de
	 * nouveau sans attendre de demande.
	 */
	public static function getManageRemovedMail(\structure\Structure $eStructureAmap, \structure\Structure $eStructureProducer, \user\User $eUser, string $url): array {

		$title = s("{amap} ne gère plus vos contrats en votre nom", ['amap' => encode($eStructureAmap['name'])]);
		$subject = s("{amap} ne gère plus vos contrats en votre nom", ['amap' => $eStructureAmap['name']]);

		$before = s("Bonjour,")."\n\n";
		$before .= s("{user}, du bureau de {amap}, a retiré l'autorisation de gérer vos contrats en votre nom. Les contrats déjà publiés vont à leur terme. Vous pouvez de nouveau autoriser l'AMAP depuis l'onglet Paramétrage.", ['user' => $eUser->getName(), 'amap' => encode($eStructureAmap['name'])]);

		return self::getManageProducerMail($eStructureAmap, $eStructureProducer, $title, $subject, $before, s("Voir vos paramètres"), $url);

	}

	/** La forme des courriels de la gestion à la structure qui livre, celle de `getReferentCreatedMail()`. */
	private static function getManageProducerMail(\structure\Structure $eStructureAmap, \structure\Structure $eStructureProducer, string $title, string $subject, string $before, string $buttonLabel, string $url): array {

		$reason = s("Vous recevez ce message parce que {structure} livre {amap}.", ['structure' => encode($eStructureProducer['name']), 'amap' => encode($eStructureAmap['name'])]);

		// La version texte, que `formatRows()` écrit sans titre, le prend en tête pour rester lisible seule.
		$text = \main\MailStructureUi::toText($title)."\n\n";
		$text .= \main\MailStructureUi::toText($before)."\n\n";
		$text .= $buttonLabel."\n".$url."\n\n";
		$text .= \main\MailStructureUi::toText($reason);

		$rows = self::getTitle($title);
		$rows .= \main\MailStructureUi::getText(nl2br($before));
		$rows .= \main\MailStructureUi::getAction($buttonLabel, $url);

		return \main\MailStructureUi::formatRows($eStructureAmap, $subject, $text, $rows, after: $reason);

	}

	/**
	 * L'accord de la structure qui livre, au bureau qui avait demandé. Sans bouton, comme
	 * `getProducerLeftMail()` : le bureau n'a rien à faire, il compose désormais depuis le contrat.
	 * `$toRequester` faux quand le courriel va à l'adresse de l'AMAP, que la demande ne désigne pas.
	 */
	public static function getManageGrantedMail(\structure\Structure $eStructureAmap, \structure\Structure $eStructureProducer, string $requestedAt, bool $toRequester): array {

		$title = s("{producer} accepte que l'AMAP gère ses contrats en son nom", ['producer' => encode($eStructureProducer['name'])]);
		$subject = s("{producer} accepte que l'AMAP gère ses contrats en son nom", ['producer' => $eStructureProducer['name']]);

		$before = s("Bonjour,")."\n\n";
		$before .= $toRequester
			? s("{producer} a accepté la demande que vous avez faite le {date}.", ['producer' => encode($eStructureProducer['name']), 'date' => \util\DateUi::numeric($requestedAt, \util\DateUi::DATE)])
			: s("{producer} a accepté la demande faite le {date} par le bureau.", ['producer' => encode($eStructureProducer['name']), 'date' => \util\DateUi::numeric($requestedAt, \util\DateUi::DATE)]);
		$before .= ' '.s("Le bureau et ses référents peuvent désormais gérer ses contrats avec les produits qu'il vend aux particuliers.");

		$reason = s("Vous recevez ce message parce que vous gérez {value}.", encode($eStructureAmap['name']));

		$text = \main\MailStructureUi::toText($title)."\n\n";
		$text .= \main\MailStructureUi::toText($before)."\n\n";
		$text .= \main\MailStructureUi::toText($reason);

		$rows = self::getTitle($title);
		$rows .= \main\MailStructureUi::getText(nl2br($before));

		return \main\MailStructureUi::formatRows($eStructureAmap, $subject, $text, $rows, after: $reason);

	}

	/**
	 * L'annulation d'une distribution par le bureau (G9-19 T4), au nom du collectif, à chaque adhérent
	 * qui y avait un panier, quand le bureau choisit de prévenir. Ses paniers du jour sont déduits.
	 *
	 * Un panier reporté sur cette date, par l'absence de l'adhérent ou par un report d'avant son
	 * retrait, part à la suivante de son contrat (G11-05), et l'e-mail la nomme :
	 * `$cSubscriptionDistributionMoved` porte ces paniers, chacun avec `eDistributionNext`. `$deducted`
	 * est faux quand ce sont ses seuls paniers du jour : rien ne lui est déduit.
	 */
	public static function getDistributionCanceledMail(\structure\Structure $eStructureAmap, Distribution $eDistribution, \selling\Customer $eCustomer, bool $deducted = TRUE, \Collection $cSubscriptionDistributionMoved = new \Collection()): array {

		$date = self::getDate($eDistribution);

		$title = s("La distribution du {date} est annulée", ['date' => $date]);

		$consequences = [];

		if($deducted) {
			$consequences[] = s("Le montant de vos contrats ne compte plus cette distribution.");
		}

		foreach($cSubscriptionDistributionMoved as $eSubscriptionDistribution) {
			$consequences[] = s("Votre panier du {from}, reporté sur cette date, passe au {date}.", [
				'from' => self::getDate($eSubscriptionDistribution['distribution']),
				'date' => self::getDate($eSubscriptionDistribution['eDistributionNext'])
			]);
		}

		$hello = ($eCustomer['firstName'] === NULL) ? s("Bonjour,") : s("Bonjour {value},", encode($eCustomer['firstName']));

		$before = $hello."\n\n".s("{amap} annule la distribution du {date}.", ['amap' => encode($eStructureAmap['name']), 'date' => $date])."\n".implode("\n", $consequences);

		// Le bouton mène là où le panier sera : la date où part le seul panier qui reste, la date annulée
		// sinon.
		if($deducted === FALSE and $cSubscriptionDistributionMoved->notEmpty()) {
			$eDistributionButton = $cSubscriptionDistributionMoved->first()['eDistributionNext'];
		} else {
			$eDistributionButton = $eDistribution;
		}

		$buttonLabel = s("Voir ma distribution");
		$buttonUrl = \Lime::getUrl().HomeUi::urlDistribution($eStructureAmap, $eDistributionButton['shopDate']['deliveryDate']);

		$reason = s("Vous recevez ce message parce qu'un panier vous attendait à cette distribution.");

		$text = \main\MailStructureUi::toText($before)."\n\n";
		$text .= $buttonLabel."\n".$buttonUrl."\n\n";
		$text .= \main\MailStructureUi::toText($reason);

		$rows = self::getTitle($title);
		$rows .= \main\MailStructureUi::getText(nl2br($before));
		$rows .= \main\MailStructureUi::getAction($buttonLabel, $buttonUrl);

		return \main\MailStructureUi::formatRows($eStructureAmap, $title, $text, $rows, after: $reason);

	}

	/**
	 * La même annulation, au producteur qui livrait des paniers ce jour-là, au nom du collectif.
	 * `$deducted` compte ses paniers du jour que l'annulation déduit et `$moved` ceux qui, reportés sur
	 * cette date, passent à la suivante de leur contrat (G11-05) : chacun se dit tel qu'il est traité.
	 */
	public static function getDistributionCanceledProducerMail(\structure\Structure $eStructureAmap, Producer $eProducer, Distribution $eDistribution, int $deducted, int $moved): array {

		$eStructureProducer = $eProducer['producer'];
		$amap = encode($eStructureAmap['name']);
		$date = self::getDate($eDistribution);

		$title = s("{amap} annule la distribution du {date}", ['amap' => $amap, 'date' => $date]);

		$consequences = [];

		if($deducted > 0) {
			$consequences[] = ($moved > 0)
				? s("Le montant des contrats ne compte plus vos autres livraisons de ce jour.")
				: s("Le montant des contrats ne compte plus vos livraisons de ce jour.");
		}

		if($moved > 0) {
			$consequences[] = p("La livraison reportée sur cette date passe à la distribution suivante de son contrat.", "Les {value} livraisons reportées sur cette date passent à la distribution suivante de leur contrat.", $moved);
		}

		$before = s("Bonjour,")."\n\n".s("{amap} annule la distribution du {date}.", ['amap' => $amap, 'date' => $date])."\n".implode("\n", $consequences);

		$buttonLabel = s("Voir mes distributions");
		$buttonUrl = \Lime::getUrl().ListUi::urlAmap($eStructureProducer, $eProducer);

		$reason = s("Vous recevez ce message parce que vous livrez des contrats de {value}.", $amap);

		$text = \main\MailStructureUi::toText($before)."\n\n";
		$text .= $buttonLabel."\n".$buttonUrl."\n\n";
		$text .= \main\MailStructureUi::toText($reason);

		$rows = self::getTitle($title);
		$rows .= \main\MailStructureUi::getText(nl2br($before));
		$rows .= \main\MailStructureUi::getAction($buttonLabel, $buttonUrl);

		return \main\MailStructureUi::formatRows($eStructureAmap, $title, $text, $rows, after: $reason);

	}

	/**
	 * Le déplacement d'une distribution par le bureau (G10-12), au nom du collectif, à chaque adhérent
	 * qui y a un panier, quand le bureau choisit de prévenir. Le jour quitté n'a plus de distribution à
	 * lui : il arrive en date, et prend l'année quand le nouveau jour la porte.
	 *
	 * `$returned` : la distribution revient à son jour prévu au départ, et l'e-mail ne nomme que lui.
	 */
	public static function getDistributionMovedMail(\structure\Structure $eStructureAmap, Distribution $eDistribution, string $deliveryDateBefore, \selling\Customer $eCustomer, bool $returned): array {

		$values = [
			'amap' => encode($eStructureAmap['name']),
			'before' => lcfirst(DistributionUi::getDayTitle($deliveryDateBefore, $eDistribution['withYear'])),
			'date' => self::getDate($eDistribution)
		];

		if($returned) {
			$title = s("La distribution a lieu le {date}, son jour prévu au départ", $values);
			$sentence = s("La distribution de {amap} a lieu le {date}, son jour prévu au départ.", $values);
		} else {
			$title = s("La distribution du {before} passe au {date}", $values);
			$sentence = s("{amap} déplace la distribution du {before} au {date}.", $values);
		}

		$hello = ($eCustomer['firstName'] === NULL) ? s("Bonjour,") : s("Bonjour {value},", encode($eCustomer['firstName']));

		$before = $hello."\n\n".$sentence."\n".s("Vos produits vous y attendent, et rien ne change à leur montant.");

		$buttonLabel = s("Voir ma distribution");
		$buttonUrl = \Lime::getUrl().HomeUi::urlDistribution($eStructureAmap, $eDistribution['shopDate']['deliveryDate']);

		$reason = s("Vous recevez ce message parce qu'un panier vous attend à cette distribution.");

		$text = \main\MailStructureUi::toText($before)."\n\n";
		$text .= $buttonLabel."\n".$buttonUrl."\n\n";
		$text .= \main\MailStructureUi::toText($reason);

		$rows = self::getTitle($title);
		$rows .= \main\MailStructureUi::getText(nl2br($before));
		$rows .= \main\MailStructureUi::getAction($buttonLabel, $buttonUrl);

		return \main\MailStructureUi::formatRows($eStructureAmap, $title, $text, $rows, after: $reason);

	}

	/** Le même déplacement, au producteur qui livre des paniers ce jour-là, au nom du collectif. */
	public static function getDistributionMovedProducerMail(\structure\Structure $eStructureAmap, Producer $eProducer, Distribution $eDistribution, string $deliveryDateBefore, bool $returned): array {

		$values = [
			'amap' => encode($eStructureAmap['name']),
			'before' => lcfirst(DistributionUi::getDayTitle($deliveryDateBefore, $eDistribution['withYear'])),
			'date' => self::getDate($eDistribution)
		];

		// Le titre est aussi le sujet de l'e-mail, qui n'est pas du HTML : il prend le nom du collectif
		// tel quel, et s'encode entier là où il s'affiche (`getTitle()`).
		$valuesTitle = ['amap' => $eStructureAmap['name']] + $values;

		if($returned) {
			$title = s("La distribution de {amap} a lieu le {date}, son jour prévu au départ", $valuesTitle);
			$sentence = s("La distribution de {amap} a lieu le {date}, son jour prévu au départ.", $values)."\n".s("Vos livraisons de ce jour y sont attendues, et vos ventes déjà créées reviennent à cette date.");
		} else {
			$title = s("{amap} déplace la distribution du {before} au {date}", $valuesTitle);
			$sentence = s("{amap} déplace la distribution du {before} au {date}.", $values)."\n".s("Vos livraisons de ce jour y sont attendues, et vos ventes déjà créées suivent la nouvelle date.");
		}

		$before = s("Bonjour,")."\n\n".$sentence;

		$buttonLabel = s("Voir mes distributions");
		$buttonUrl = \Lime::getUrl().ListUi::urlAmap($eProducer['producer'], $eProducer);

		$reason = s("Vous recevez ce message parce que vous livrez des contrats de {value}.", $values['amap']);

		$text = \main\MailStructureUi::toText($before)."\n\n";
		$text .= $buttonLabel."\n".$buttonUrl."\n\n";
		$text .= \main\MailStructureUi::toText($reason);

		$rows = self::getTitle(encode($title));
		$rows .= \main\MailStructureUi::getText(nl2br($before));
		$rows .= \main\MailStructureUi::getAction($buttonLabel, $buttonUrl);

		return \main\MailStructureUi::formatRows($eStructureAmap, $title, $text, $rows, after: $reason);

	}

	/**
	 * La permanence qu'une distribution annulée retire (G9-19 T4), à la personne inscrite, au nom du
	 * collectif. Toujours envoyé : le poste disparaît avec la date, et l'inscrit l'apprendrait sinon en
	 * venant pour rien.
	 */
	public static function getDutyCanceledMail(\structure\Structure $eStructureAmap, Duty $eDuty, \selling\Customer $eCustomer): array {

		$eDistribution = $eDuty['distribution'];

		$date = self::getDate($eDistribution);

		$hello = ($eCustomer['firstName'] === NULL) ? s("Bonjour,") : s("Bonjour {value},", encode($eCustomer['firstName']));

		$before = $hello."\n\n".s("La distribution du {date} est annulée, et la permanence que vous deviez y tenir n'a plus lieu.", ['date' => $date]);

		$reason = s("Vous recevez ce message parce que vous étiez inscrit·e à cette permanence.");

		$facts = self::getFacts($eDistribution, $eDuty);

		$text = \main\MailStructureUi::toText($before)."\n\n";
		$text .= \main\MailStructureUi::getItemsText($facts)."\n";
		$text .= \main\MailStructureUi::toText($reason);

		$rows = self::getTitle(s("Votre permanence n'a plus lieu"));
		$rows .= \main\MailStructureUi::getText(nl2br($before));
		$rows .= \main\MailStructureUi::getItems($facts);

		return \main\MailStructureUi::formatRows($eStructureAmap, s("Votre permanence du {date} n'a plus lieu", ['date' => $date]), $text, $rows, after: $reason);

	}

	/**
	 * Ce qui reste à régler pour une distribution (`RemindLib::remindPaymentByAmap()`) : ce qui manque
	 * à chaque cagnotte, avec la recharge en ligne quand le producteur l'ouvre, la somme du jour d'un
	 * contrat réglé à la distribution, puis
	 * sa cotisation selon le moyen qu'elle a annoncé. Annoncée par virement, la cotisation sort de la
	 * liste à apporter : une phrase, puis l'IBAN et le libellé en faits, que le virement recopie
	 * (planche glacon-9, thème 12, tour 3).
	 *
	 * La permanence s'y dit quand le rappel de permanence ne partira pas pour elle (H13).
	 *
	 * Le pied porte un lien par souscription citée, le rappel s'éteignant par souscription (H14).
	 */
	public static function getPaymentRemindMail(Distribution $eDistribution, \mail\Customize $eCustomize): array {

		$eDistribution->expects(['eConfiguration', 'recipient']);

		$reason = s("Vous recevez ce message parce que des règlements sont attendus à cette distribution.");

		return self::getCustomizedRemindMail(Configuration::CUSTOMIZE_REMIND_PAYMENT, $eDistribution, $eCustomize, ...self::getRemindFooter($reason, self::getPaymentLinks($eDistribution)));

	}

	/**
	 * Un lien par souscription citée, le rappel des règlements et la relance des impayés s'éteignant
	 * ensemble, par souscription.
	 */
	protected static function getPaymentLinks(Distribution $eDistribution): array {

		$eStructureAmap = $eDistribution['eConfiguration']['amap'];
		$recipientLinks = $eDistribution['recipient']['links'];

		$links = [];

		foreach($recipientLinks as $link) {

			$linkLabel = (count($recipientLinks) === 1) ?
				s("Ne plus recevoir ce rappel") :
				s("Ne plus recevoir ce rappel pour « {value} »", encode($link['subscription']['contract']['name']));

			$links[] = [$linkLabel, \Lime::getUrl().RemindUi::urlUnsubscribe($eStructureAmap, $link['unsubscribeKey'])];

		}

		return $links;

	}

	/** Le texte de l'e-mail des règlements : la liste, le virement de la cotisation, la permanence, et le bouton. */
	protected static function getPaymentParts(Distribution $eDistribution): array {

		$eDistribution->expects(['eConfiguration', 'recipient', 'daysBefore']);

		$eConfiguration = $eDistribution['eConfiguration'];
		$eStructureAmap = $eConfiguration['amap'];
		$recipient = $eDistribution['recipient'];
		$eCustomer = $recipient['customer'];

		$date = self::getDate($eDistribution);

		$when = match($eDistribution['daysBefore']) {
			0 => s("d'aujourd'hui, {date}", ['date' => $date]),
			1 => s("de demain, {date}", ['date' => $date]),
			default => s("du {date}", ['date' => $date])
		};

		$lines = [];

		// La recharge suit sa ligne, par son rang dans `$lines` : le lien dans l'e-mail, l'adresse en
		// clair dans le texte. Seules les cagnottes qui se rechargent en ligne en ont une.
		$refills = [];

		foreach($recipient['wallets'] as $eCustomerWallet) {

			$lines[] = s("Il manque {amount} dans votre cagnotte chez {producer}", [
				'amount' => \util\TextUi::money($eCustomerWallet['missingAt']),
				'producer' => encode($eCustomerWallet['structure']['name'])
			]);

			if($eCustomerWallet['refill']) {
				$refills[array_key_last($lines)] = \Lime::getUrl().WalletUi::urlRefill($eCustomerWallet, HomeUi::url($eStructureAmap), \Lime::getUrl());
			}

		}

		foreach($recipient['sales'] as $line) {

			$eSubscriptionFirst = $line['cSubscription']->first();
			$contracts = array_values(array_unique($line['cSubscription']->makeArray(fn(Subscription $eSubscription) => s("« {value} »", encode($eSubscription['contract']['name'])))));

			$lines[] = p("{amount} pour le contrat {contracts}, à régler à {producer}", "{amount} pour les contrats {contracts}, à régler à {producer}", count($contracts), [
				'amount' => \util\TextUi::money($line['sale']['priceIncludingVat']),
				'contracts' => SubscriptionPaymentUi::getList($contracts),
				'producer' => encode($eSubscriptionFirst['contract']['producer']['producer']['name'])
			]);

		}

		$eMembership = $recipient['eMembership'];
		$transfer = NULL;

		if($eMembership->notEmpty()) {

			$amount = \util\TextUi::money($eMembership['remaining']);
			$method = $eMembership['method']->empty() ? NULL : $eMembership['method']['fqn'];

			if($recipient['membershipTransfer']) {
				$transfer = s("Votre cotisation de {amount} n'est pas encore arrivée. Vous pouvez la virer à {amap}.", ['amount' => $amount, 'amap' => encode($eStructureAmap['name'])]);
			} else if($method === \payment\MethodLib::CHECK) {
				$lines[] = ($eConfiguration['membershipCheckOrder'] === NULL)
					? s("{amount} pour la cotisation, par chèque", ['amount' => $amount])
					: s("{amount} pour la cotisation, par chèque à l'ordre de {order}", ['amount' => $amount, 'order' => encode($eConfiguration['membershipCheckOrder'])]);
			} else {
				$lines[] = s("{amount} pour la cotisation, à régler auprès du bureau", ['amount' => $amount]);
			}

		}

		$duty = NULL;

		if($recipient['cDuty']->notEmpty()) {

			$duties = $recipient['cDuty']->makeArray(fn(Duty $eDuty) => encode($eDuty['name']));
			$slot = DistributionUi::getSlotValue($eDistribution);

			$duty = ($slot === NULL)
				? p("Vous êtes aussi de permanence au poste {duty}.", "Vous êtes aussi de permanence aux postes {duty}.", count($duties), ['duty' => SubscriptionPaymentUi::getList($duties)])
				: p("Vous êtes aussi de permanence au poste {duty}, {slot}.", "Vous êtes aussi de permanence aux postes {duty}, {slot}.", count($duties), ['duty' => SubscriptionPaymentUi::getList($duties), 'slot' => $slot]);

		}

		$rows = '';
		$text = [];

		if($lines !== []) {

			$items = [];
			$itemsText = [];

			foreach($lines as $index => $line) {

				$items[] = isset($refills[$index])
					? $line.'<br/><a href="'.encode($refills[$index]).'">'.s("Recharger en ligne").'</a>'
					: $line;

				$itemsText[] = '- '.\main\MailStructureUi::toText($line).(isset($refills[$index]) ? "\n".'  '.s("Recharger en ligne")."\n".'  '.$refills[$index] : '');

			}

			$rows .= \main\MailStructureUi::getText('<ul style="margin: 0;"><li>'.implode('</li><li>', $items).'</li></ul>');
			$text[] = implode("\n", $itemsText);

		}

		if($transfer !== NULL) {

			$facts = [
				[s("IBAN"), encode(MembershipUi::getIban($eConfiguration['membershipIban']))],
				[s("Libellé"), encode(MembershipUi::getTransferLabel($eConfiguration['membershipTransferLabel'], $eCustomer))]
			];

			$rows .= \main\MailStructureUi::getText($transfer);
			$rows .= \main\MailStructureUi::getItems($facts);

			$text[] = \main\MailStructureUi::toText($transfer)."\n".implode("\n", \main\MailStructureUi::getItemsLines($facts));

		}

		if($duty !== NULL) {
			$rows .= \main\MailStructureUi::getText($duty);
			$text[] = \main\MailStructureUi::toText($duty);
		}

		$buttonLabel = s("Voir ma distribution");
		$buttonUrl = \Lime::getUrl().HomeUi::urlDistribution($eStructureAmap, $eDistribution['shopDate']['deliveryDate']);

		return [
			[
				'customer' => self::getCustomerHello($eCustomer),
				'structure' => encode($eStructureAmap['name']),
				'date' => $when,
				'payments' => encode(implode("\n\n", $text)),
				'link' => encode($buttonLabel."\n".$buttonUrl)
			],
			[
				'payments' => $rows,
				'link' => \main\MailStructureUi::getAction($buttonLabel, $buttonUrl)
			]
		];

	}

	/**
	 * Ce qui reste impayé une semaine après une distribution (`RemindLib::remindUnpaidByAmap()`) : la
	 * vente ou la facture de chaque producteur, puis chaque échéance d'un contrat réglé par un
	 * échéancier, dans l'ordre où elles sont échues. L'adhérent qui a réglé entre-temps lit pourquoi
	 * il reçoit tout de même le message : son producteur ne l'a pas encore noté.
	 *
	 * Le pied porte un lien par souscription citée, comme le rappel d'avant la date, dont l'extinction
	 * vaut pour les deux.
	 */
	public static function getUnpaidRemindMail(Distribution $eDistribution, \mail\Customize $eCustomize): array {

		$eDistribution->expects(['eConfiguration', 'recipient']);

		$reason = s("Vous recevez ce message parce que des règlements restent attendus après cette distribution.");

		return self::getCustomizedRemindMail(Configuration::CUSTOMIZE_REMIND_UNPAID, $eDistribution, $eCustomize, ...self::getRemindFooter($reason, self::getPaymentLinks($eDistribution)));

	}

	/** Le texte de la relance des impayés : la liste de ce qui reste dû, et le bouton vers l'onglet Règlements. */
	protected static function getUnpaidParts(Distribution $eDistribution): array {

		$eDistribution->expects(['eConfiguration', 'recipient']);

		$eStructureAmap = $eDistribution['eConfiguration']['amap'];
		$recipient = $eDistribution['recipient'];

		$lines = [];

		foreach($recipient['payers'] as $line) {

			$ePayer = $line['payer'];
			$producer = encode($line['cSubscription']->first()['contract']['producer']['producer']['name']);
			$contracts = array_values(array_unique($line['cSubscription']->makeArray(fn(Subscription $eSubscription) => s("« {value} »", encode($eSubscription['contract']['name'])))));

			$lines[] = match($ePayer::class) {
				\selling\Sale::class => p("{amount} pour le contrat {contracts}, à régler à {producer}", "{amount} pour les contrats {contracts}, à régler à {producer}", count($contracts), [
					'amount' => \util\TextUi::money($ePayer['priceIncludingVat']),
					'contracts' => SubscriptionPaymentUi::getList($contracts),
					'producer' => $producer
				]),
				\selling\Invoice::class => p("{amount} pour le contrat {contracts}, facture {number}, à régler à {producer}", "{amount} pour les contrats {contracts}, facture {number}, à régler à {producer}", count($contracts), [
					'amount' => \util\TextUi::money($ePayer['priceIncludingVat']),
					'contracts' => SubscriptionPaymentUi::getList($contracts),
					'number' => encode($ePayer['number']),
					'producer' => $producer
				])
			};

		}

		foreach($recipient['payments'] as $eSubscriptionPayment) {

			$eSubscription = $eSubscriptionPayment['subscription'];

			$lines[] = s("{amount} pour le contrat « {contract} », échéance du {date}, à régler à {producer}", [
				'amount' => \util\TextUi::money($eSubscriptionPayment['amount']),
				'contract' => encode($eSubscription['contract']['name']),
				'date' => ContractWaitingUi::getDay($eSubscriptionPayment['dueAt']),
				'producer' => encode($eSubscription['contract']['producer']['producer']['name'])
			]);

		}

		$buttonLabel = s("Voir mes règlements");
		$buttonUrl = \Lime::getUrl().HomeUi::urlSpace($eStructureAmap, 'payment');

		return [
			[
				'customer' => self::getCustomerHello($recipient['customer']),
				'structure' => encode($eStructureAmap['name']),
				'date' => self::getDate($eDistribution),
				'payments' => encode(implode("\n", array_map(fn(string $line) => '- '.\main\MailStructureUi::toText($line), $lines))),
				'link' => encode($buttonLabel."\n".$buttonUrl)
			],
			[
				'payments' => \main\MailStructureUi::getText('<ul style="margin: 0;"><li>'.implode('</li><li>', $lines).'</li></ul>'),
				'link' => \main\MailStructureUi::getAction($buttonLabel, $buttonUrl)
			]
		];

	}

	/** Le texte du rappel de permanence : la distribution, le lieu, le créneau et le poste, puis le bouton. */
	protected static function getDutyParts(Duty $eDuty): array {

		$eDuty->expects(['eConfiguration', 'eCustomer', 'distribution', 'name']);

		$eStructureAmap = $eDuty['eConfiguration']['amap'];
		$facts = self::getFacts($eDuty['distribution'], $eDuty);

		$buttonLabel = s("Voir mes permanences");
		$buttonUrl = \Lime::getUrl().VolunteerUi::url($eStructureAmap);

		return [
			[
				'customer' => self::getCustomerHello($eDuty['eCustomer']),
				'structure' => encode($eStructureAmap['name']),
				'date' => self::getDate($eDuty['distribution']),
				'duty' => encode($eDuty['name']),
				'facts' => encode(implode("\n", \main\MailStructureUi::getItemsLines($facts))),
				'link' => encode($buttonLabel."\n".$buttonUrl)
			],
			[
				'facts' => \main\MailStructureUi::getItems($facts),
				'link' => \main\MailStructureUi::getAction($buttonLabel, $buttonUrl)
			]
		];

	}

	/** Le prénom quand la fiche le porte, sinon le nom : « Bonjour @customer, ». */
	protected static function getCustomerHello(\selling\Customer $eCustomer): string {
		return encode($eCustomer['firstName'] ?? $eCustomer->getName());
	}

	/**
	 * La note de pied d'un rappel : sa raison, puis ses liens de désinscription. La version texte écrit
	 * chaque adresse sous son libellé, que `toText()` perdrait.
	 *
	 * @param list<array{0: string, 1: string}> $links le libellé et l'adresse de chaque lien
	 * @return array{0: string, 1: string} le pied en HTML, puis en texte
	 */
	protected static function getRemindFooter(string $reason, array $links): array {

		$footer = $reason;
		$footerText = \main\MailStructureUi::toText($reason);

		foreach($links as [$linkLabel, $linkUrl]) {
			$footer .= '<br/><a href="'.encode($linkUrl).'" style="color: inherit;">'.$linkLabel.'</a>';
			$footerText .= "\n".\main\MailStructureUi::toText($linkLabel)."\n".$linkUrl;
		}

		return [$footer, $footerText];

	}

	/**
	 * Un e-mail de la page Rappels aux adhérents, sur le texte que le bureau a écrit quand il en a écrit
	 * un. L'envoi passe le pied ; l'aperçu montré au bureau s'en passe toujours, parce que les liens de
	 * désinscription y sont signés pour un adhérent (`RemindLib::getUnsubscribeKey()`).
	 */
	public static function getCustomizedRemindMail(string $type, \Element $e, \mail\Customize $eCustomize, ?string $footer = NULL, ?string $footerText = NULL): array {

		[$subject, $template] = self::getCustomizeDefault($type);

		if($eCustomize->notEmpty()) {

			$template = $eCustomize['template'];

			if($eCustomize['subject'] !== NULL) {
				$subject = $eCustomize['subject'];
			}

		}

		return \mail\CustomizeUi::getMail(
			$e['eConfiguration']['amap'],
			$subject,
			$template,
			self::getCustomizeValues($type, $e),
			self::getCustomizeBlocks($type, $e),
			$footer,
			$footerText
		);

	}

	public static function getCustomizeTitle(string $type): string {

		return match($type) {
			Configuration::CUSTOMIZE_REMIND_DISTRIBUTION => s("Personnaliser l'e-mail de la distribution"),
			Configuration::CUSTOMIZE_REMIND_PAYMENT => s("Personnaliser l'e-mail de ce qui reste à régler"),
			Configuration::CUSTOMIZE_REMIND_UNPAID => s("Personnaliser l'e-mail de relance des impayés"),
			Configuration::CUSTOMIZE_REMIND_DUTY => s("Personnaliser l'e-mail de rappel de permanence")
		};

	}

	public static function getCustomizeVariables(string $type): array {

		return match($type) {
			Configuration::CUSTOMIZE_REMIND_DISTRIBUTION => [
				'customer' => s("Prénom de l'adhérent, ou son nom"),
				'structure' => s("Nom de l'AMAP"),
				'date' => s("Date de la distribution"),
				'content' => s("Le point de retrait, le créneau et ce que l'adhérent retire ou peut commander chez chaque producteur, en tableaux, sur une ligne seule"),
				'link' => s("Le bouton vers la distribution, sur une ligne seule")
			],
			Configuration::CUSTOMIZE_REMIND_PAYMENT => [
				'customer' => s("Prénom de l'adhérent, ou son nom"),
				'structure' => s("Nom de l'AMAP"),
				'date' => s("Date de la distribution, précédée de « du », ou de « d'aujourd'hui » ou « de demain » quand c'est le cas"),
				'payments' => s("Ce qui reste à régler, en liste, sur une ligne seule"),
				'link' => s("Le bouton vers la distribution, sur une ligne seule")
			],
			Configuration::CUSTOMIZE_REMIND_UNPAID => [
				'customer' => s("Prénom de l'adhérent, ou son nom"),
				'structure' => s("Nom de l'AMAP"),
				'date' => s("Date de la distribution"),
				'payments' => s("Les règlements attendus, en liste, sur une ligne seule"),
				'link' => s("Le bouton vers l'AMAP, sur une ligne seule")
			],
			Configuration::CUSTOMIZE_REMIND_DUTY => [
				'customer' => s("Prénom de l'adhérent, ou son nom"),
				'structure' => s("Nom de l'AMAP"),
				'date' => s("Date de la distribution"),
				'duty' => s("Nom du poste"),
				'facts' => s("La distribution, le lieu, le créneau et le poste, en tableau, sur une ligne seule"),
				'link' => s("Le bouton vers les permanences, sur une ligne seule")
			]
		};

	}

	public static function getCustomizeValues(string $type, \Element $e): array {
		return self::getCustomizeParts($type, $e)[0];
	}

	public static function getCustomizeBlocks(string $type, \Element $e): array {
		return self::getCustomizeParts($type, $e)[1];
	}

	/** Les variables, encodées pour le HTML, puis les blocs d'un e-mail : les deux se calculent ensemble. */
	protected static function getCustomizeParts(string $type, \Element $e): array {

		return match($type) {
			Configuration::CUSTOMIZE_REMIND_DISTRIBUTION => self::getDistributionParts($e),
			Configuration::CUSTOMIZE_REMIND_PAYMENT => self::getPaymentParts($e),
			Configuration::CUSTOMIZE_REMIND_UNPAID => self::getUnpaidParts($e),
			Configuration::CUSTOMIZE_REMIND_DUTY => self::getDutyParts($e)
		};

	}

	public static function getCustomizeDefault(string $type): array {

		return match($type) {
			Configuration::CUSTOMIZE_REMIND_DISTRIBUTION => [
				s("Votre distribution du @date"),
				s("Bonjour @customer,

Voici ce qui vous concerne à la distribution du @date.

@content

@link")
			],
			Configuration::CUSTOMIZE_REMIND_PAYMENT => [
				s("À régler pour la distribution @date"),
				s("Bonjour @customer,

Voici ce qu'il vous reste à régler pour la distribution @date.

@payments

@link")
			],
			Configuration::CUSTOMIZE_REMIND_UNPAID => [
				s("Encore à régler pour la distribution du @date"),
				s("Bonjour @customer,

La distribution du @date est passée, et voici ce que vos producteurs n'ont pas encore reçu.

@payments

Si vous avez déjà réglé, votre producteur ne l'a pas encore noté et vous n'avez rien à faire.

@link")
			],
			Configuration::CUSTOMIZE_REMIND_DUTY => [
				s("Votre permanence du @date"),
				s("Bonjour @customer,

Vous tenez une permanence à la distribution du @date.

@facts

Si vous ne pouvez plus venir, prévenez-nous au plus vite en répondant à cet e-mail, pour que quelqu'un d'autre prenne le poste.

@link")
			]
		};

	}

	/**
	 * Au producteur, quand le bureau pose des dates et coche « Prévenir les producteurs »
	 * (`DistributionLib::notifyCreated()`). Aucun ne tient d'office une date neuve : l'e-mail lui dit la
	 * période et le mène à ses distributions, où il choisit les siennes. L'AMAP lui parle en son nom,
	 * comme à l'annonce d'un contrat publié (`ContractUi::getPublishedMail()`), et la réponse va au
	 * bureau. Les dates portent leur année : l'e-mail se lit parfois des mois avant elles.
	 */
	public static function getDistributionCreatedMail(\structure\Structure $eStructureAmap, Producer $eProducer, string $from, string $to): array {

		if($from === $to) {
			$intro = s("Bonjour,")."\n\n".s("{amap} a posé une nouvelle distribution le {date}. Choisissez-la si vous la livrez.", [
				'amap' => encode($eStructureAmap['name']),
				'date' => lcfirst(DistributionUi::getDayTitle($from, TRUE))
			]);
		} else {
			$intro = s("Bonjour,")."\n\n".s("{amap} a posé de nouvelles distributions du {from} au {to}. Choisissez celles que vous livrez.", [
				'amap' => encode($eStructureAmap['name']),
				'from' => lcfirst(DistributionUi::getDayTitle($from, TRUE)),
				'to' => lcfirst(DistributionUi::getDayTitle($to, TRUE))
			]);
		}

		$url = \Lime::getUrl().ListUi::urlAmap($eProducer['producer'], $eProducer);

		$rows = \main\MailStructureUi::getText(nl2br($intro));
		$rows .= \main\MailStructureUi::getAction(s("Choisir mes distributions"), $url);

		$text = \main\MailStructureUi::toText($intro)."\n\n".$url;

		$subject = ($from === $to)
			? s("Nouvelle distribution dans {amap}", ['amap' => $eStructureAmap['name']])
			: s("Nouvelles distributions dans {amap}", ['amap' => $eStructureAmap['name']]);

		return \main\MailStructureUi::formatRows($eStructureAmap, $subject, $text, $rows);

	}

	/**
	 * Au producteur dont le bureau vient d'archiver le contrat (`BalanceLib::sendProducer()`), au nom
	 * de l'AMAP, comme l'annonce de nouvelles distributions (`getDistributionCreatedMail()`), et la
	 * réponse va au bureau. Le contrat dit ce qu'il a livré et signé, puis ce que ses cagnottes n'ont
	 * pas réglé des distributions déjà livrées et ce qui reste à régler hors des cagnottes, quand il en
	 * reste, comme les chiffres du bilan, et mène à son bilan, qui détaille chaque adhérent : l'e-mail
	 * ne le recopie pas.
	 */
	public static function getContractBalanceMail(Contract $eContract, array $figures): array {

		$eStructureAmap = $eContract['producer']['amap'];
		$eStructureProducer = $eContract['producer']['producer'];

		$intro = s("Bonjour,")."\n\n".s("{amap} a archivé votre contrat « {contract} ». Voici son bilan.", [
			'amap' => encode($eStructureAmap['name']),
			'contract' => encode($eContract['name'])
		]);

		$after = s("Pour poser une question sur ce bilan au bureau, répondez à cet e-mail.");

		$lines = [
			s("{delivered} livrés sur {signed} signés", [
				'delivered' => \util\TextUi::money($figures['deliveredAmount']),
				'signed' => \util\TextUi::money($figures['signed'])
			])
		];

		if($figures['unpaid'] > 0.0) {
			$lines[] = s("{value} à régler sur les cagnottes", \util\TextUi::money($figures['unpaid']));
		}

		if($figures['owed'] > 0.0) {
			$lines[] = ($figures['unpaid'] === NULL) ? s("{value} à régler", \util\TextUi::money($figures['owed'])) : s("{value} à régler hors des cagnottes", \util\TextUi::money($figures['owed']));
		}

		$url = \Lime::getUrl().ContractUi::urlContract($eStructureProducer, $eContract, 'bilan');

		$rows = \main\MailStructureUi::getText(nl2br($intro));
		$rows .= \main\MailStructureUi::getPanel(encode($eContract['name']), implode('<br/>', $lines).'<br/>'.\main\MailStructureUi::linkTag($url).s("Voir le bilan").'</a>');
		$rows .= \main\MailStructureUi::getText($after);

		$text = \main\MailStructureUi::toText($intro)."\n\n".$eContract['name']."\n".implode("\n", $lines)."\n".$url."\n\n".$after;

		$subject = s("Le bilan de votre contrat « {contract} » dans {amap}", ['contract' => $eContract['name'], 'amap' => $eStructureAmap['name']]);

		return \main\MailStructureUi::formatRows($eStructureAmap, $subject, $text, $rows);

	}

}
?>
