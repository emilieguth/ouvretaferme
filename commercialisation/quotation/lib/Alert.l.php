<?php
namespace quotation;

/**
 * L'e-mail mensuel des relevés de prix.
 *
 * Des relevés de prix ne meurent pas d'un refus mais d'un oubli : les prix restent
 * valables VALIDITY_MONTHS mois, et personne ne tient ce calendrier de tête.
 * L'envoi porte donc deux choses à la fois — le document des prix du moment,
 * qu'on ouvre parce qu'on en a besoin, et le rappel de confirmer les siens.
 *
 * Il part le 1er du mois, à la fréquence choisie par chaque structure sur son
 * écran de saisie. Le consentement n'a pas de champ à lui : une fréquence à NULL
 * vaut « pas d'e-mail », et c'est l'état de départ.
 */
class AlertLib {

	/**
	 * Les structures à qui écrire ce jour-là.
	 *
	 * La requête part de la configuration et non des structures : c'est elle qui
	 * porte la fréquence — donc le consentement — et la date du dernier envoi. Ce sont donc
	 * les configurations qui sont rendues, structure comprise — l'envoi a besoin des
	 * deux, et les relire ensuite ferait une requête par destinataire.
	 *
	 * Le vivier est `Feature.hasQuotation` : le drapeau est posé à la première
	 * saisie et ne retombe jamais. Une structure dont les prix ont expiré le garde
	 * donc et continue de recevoir l'e-mail — c'est voulu, c'est précisément elle
	 * qu'il s'agit de ramener.
	 */
	public static function getRecipients(string $date): \Collection {

		$cConfiguration = Configuration::model()
			->select([
				'id',
				'structure' => \structure\Structure::getSelection(),
				'quotationAlert',
				'quotationAlertAt',
			])
			->where('quotationAlert IS NOT NULL')
			->whereStructure('IN', self::getStructuresWithQuotation())
			->getCollection();

		$cConfigurationDue = new \Collection();

		foreach($cConfiguration as $eConfiguration) {

			$eStructure = $eConfiguration['structure'];

			if($eStructure->empty() or $eStructure['legalEmail'] === NULL) {
				continue;
			}

			if(self::isDue($eConfiguration, $date) === FALSE) {
				continue;
			}

			$cConfigurationDue[$eConfiguration['id']] = $eConfiguration;

		}

		return $cConfigurationDue;

	}

	/**
	 * L'échéance est-elle atteinte pour cette structure ?
	 *
	 * Comptée depuis le dernier envoi et non sur le numéro du mois : quelqu'un qui
	 * accepte l'e-mail en février avec une fréquence trimestrielle reçoit le
	 * premier le 1er mars, pas en avril. C'est aussi ce qui rend le cron rejouable
	 * — un second passage le même jour ne réécrit à personne.
	 *
	 * `modify('+n month')` déborderait sur un 31, mais `quotationAlertAt` porte
	 * toujours un 1er du mois : c'est le seul jour où le cron tourne.
	 */
	public static function isDue(Configuration $eConfiguration, string $date): bool {

		if($eConfiguration['quotationAlertAt'] === NULL) {
			return TRUE;
		}

		$months = self::getFrequencyMonths($eConfiguration['quotationAlert']);

		$next = new \DateTime($eConfiguration['quotationAlertAt'])
			->modify('+'.$months.' month')
			->format('Y-m-d');

		return ($next <= $date);

	}

	public static function getFrequencyMonths(string $frequency): int {

		return match($frequency) {
			Configuration::MONTHLY => 1,
			Configuration::BIMONTHLY => 2,
			Configuration::QUARTERLY => 3,
		};

	}

	/**
	 * Les structures entrées dans les relevés de prix, telles que le drapeau les désigne.
	 */
	private static function getStructuresWithQuotation(): \Collection {

		return \structure\Feature::model()
			->select(['structure'])
			->whereHasQuotation(TRUE)
			->whereStructure('NOT IN', \structure\StructureSetting::FIXTURE_STRUCTURES)
			->getCollection()
			->getColumnCollection('structure');

	}

	/**
	 * Les structures que les relevés de prix comptent parmi les leurs.
	 *
	 * `Feature.hasQuotation` et non un prix vivant : le drapeau est posé une fois,
	 * quand la ferme enregistre ses premiers prix, et il ne retombe jamais. Il dit
	 * donc « cette ferme est entrée dans les relevés de prix », pas « elle y est à jour ».
	 */
	public static function getWithFeature(): \Collection {

		return \structure\Structure::model()
			->select(\structure\Structure::getSelection())
			->whereId('IN', self::getStructuresWithQuotation())
			->getCollection();

	}

	/**
	 * Envoie les prix du moment à une structure.
	 *
	 * Le document arrive déjà construit : il est le même pour tout le monde — vente
	 * directe, France entière — et le régénérer par destinataire lancerait un
	 * navigateur sans tête par e-mail.
	 *
	 * La date d'envoi est enregistrée juste après, une structure à la fois : une
	 * interruption au milieu de la boucle ne doit ni rejouer les envois déjà faits
	 * ni sauter les autres au passage suivant.
	 */
	public static function send(Configuration $eConfiguration, string $date, string $pdf): void {

		$eStructure = $eConfiguration['structure'];

		$content = new MailUi()->getMonthlyMail($eStructure, $date);

		new \mail\SendLib()
			->setTo($eStructure['legalEmail'])
			->setContent(...$content)
			->addAttachment($pdf, PdfLib::getFilename($date), 'application/pdf')
			->send();

		self::markSent($eConfiguration);

	}

	private static function markSent(Configuration $eConfiguration): void {

		$eConfiguration['quotationAlertAt'] = \Clock::date();

		ConfigurationLib::update($eConfiguration, ['quotationAlertAt']);

	}

	/**
	 * Enregistre la fréquence choisie, l'absence de choix valant refus.
	 *
	 * Un seul champ porte les deux : `quotationAlert` à NULL, c'est « pas
	 * d'e-mail ». Rien à synchroniser entre un drapeau et une fréquence, et remettre
	 * le consentement à zéro pour tout le monde tient dans un UPDATE.
	 *
	 * La valeur traverse build() plutôt qu'une affectation directe — c'est une
	 * valeur postée, et l'enum est vérifié là où il l'est pour tout le monde, API
	 * comprise. Le watcher se conclut avant l'écriture : sans lui, une valeur forgée
	 * laisserait un fail derrière elle sans que personne ne le valide, et l'ancienne
	 * fréquence serait réécrite comme si de rien n'était.
	 */
	public static function updateSubscription(\structure\Structure $eStructure, array $input): void {

		$eConfiguration = $eStructure->conf(Configuration::class);

		$fw = new \FailWatch();

		$eConfiguration->build(['quotationAlert'], $input);

		$fw->validate();

		// ConfigurationLib::update() attend la liste des propriétés à écrire, pas un
		// tableau de valeurs : la valeur se pose sur l'élément avant l'appel.
		ConfigurationLib::update($eConfiguration, ['quotationAlert']);

	}

	/**
	 * Le lien de désinscription de l'e-mail : la valeur ne vient pas d'un formulaire,
	 * elle est posée directement.
	 */
	public static function unsubscribe(\structure\Structure $eStructure): void {

		$eConfiguration = $eStructure->conf(Configuration::class);
		$eConfiguration['quotationAlert'] = NULL;

		ConfigurationLib::update($eConfiguration, ['quotationAlert']);

	}

}
?>
