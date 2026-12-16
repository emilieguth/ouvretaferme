<?php
namespace company;

/**
 * Les adresses de dépôt des justificatifs par e-mail (E-1). Elles vivent en base commune, parce qu'un
 * e-mail n'arrive qu'avec son adresse et que la base d'une structure ne s'ouvre qu'une fois la
 * structure connue. Aucune ne se supprime : la table est l'historique, et une adresse expirée reste
 * attribuée à sa structure (E-1d). La seule modification est l'échéance d'un code sorti de la structure,
 * avancée et jamais repoussée (`expire()`).
 *
 * Le renouvellement se fait à la lecture, sans tâche planifiée : la page des justificatifs et la
 * réception d'un e-mail suffisent à le déclencher, et seule la seconde a besoin d'une adresse en cours
 * le jour où une structure n'a plus ouvert la page depuis un an.
 */
class ProofAddressLib extends ProofAddressCrud {

	// Une adresse vaut un an : chaque renouvellement casse les règles de transfert et les adresses données
	// aux fournisseurs (E-1c, décidé le 2026-10-26)
	const VALIDITY = '1 year';

	// La suivante naît 48 h avant l'expiration, et les deux marchent pendant ce temps (E-1c)
	const RENEWAL_HOURS = 48;

	// La partie lisible de l'adresse (E-1b)
	const NAME_LENGTH = 30;

	// Ni 0, ni o, ni 1, ni l : le code se recopie aussi à la main
	const CODE_CHARACTERS = 'abcdefghijkmnpqrstuvwxyz23456789';
	const CODE_LENGTH = 8;

	/**
	 * Une structure sans accès aux justificatifs n'a pas d'adresse (E-8, E-9) :
	 * rien ne se crée pour elle, et ce qui arrive à une adresse qu'elle avait se perd comme sur un code
	 * inconnu. Une ferme de formation n'en a pas non plus : la réception répond par un vrai e-mail.
	 *
	 * Un e-mail reçu est un dépôt, qui ne passe par aucun écran : l'offre le garde ici comme `Proof::acceptCreate()`
	 * garde celui de l'écran, les justificatifs se lisant aussi sans elle (décidé le 2026-11-16).
	 */
	public static function acceptStructure(\structure\Structure $eStructure): bool {

		return (
			$eStructure->acceptRealService() and
			$eStructure->hasAccounting() and
			$eStructure->acceptProof() and
			$eStructure->acceptSoftware(\structure\Structure::SOFTWARE_MANAGEMENT)
		);

	}

	/**
	 * L'adresse en cours, créée si la structure n'en a pas ou si la sienne expire dans moins de 48 h.
	 */
	public static function getCurrent(\structure\Structure $eStructure): ProofAddress {

		$cProofAddress = self::getValid($eStructure);

		return $cProofAddress->empty() ? new ProofAddress() : $cProofAddress->last();

	}

	/**
	 * Un e-mail envoyé à l'adresse part à la lecture comme un dépôt, sans passer par aucun écran : tant que la
	 * personne connectée n'a pas accepté les dernières CGU et CGV, l'adresse ne se copie qu'après les avoir
	 * acceptées (`ProofAddressUi::accept()`). Sans l'offre de lecture, rien n'est lu et la copie est directe.
	 */
	public static function fillTosFeature(\structure\Structure $eStructure, ProofAddress $eProofAddress): void {

		// Une structure sans adresse en reçoit une vide, qui doit le rester : c'est à son vide que les écrans la reconnaissent
		if($eProofAddress->empty()) {
			return;
		}

		$eProofAddress['tosFeature'] = (
			$eStructure->acceptFeature(\structure\Structure::FEATURE_PROOF_READ) and
			\user\TosLib::isPendingForFeature(\user\ConnectionLib::getOnline())
		);

	}

	/**
	 * Les adresses qui marchent, de celle qui expire le plus tôt à l'adresse en cours : une seule, ou
	 * deux pendant les 48 h où la suivante est déjà née (E-1c).
	 */
	public static function getValid(\structure\Structure $eStructure): \Collection {

		if(self::acceptStructure($eStructure) === FALSE) {
			return new \Collection();
		}

		$cProofAddress = self::getValidByStructure($eStructure);

		if(self::needsRenewal($cProofAddress)) {
			self::renew($eStructure);
			$cProofAddress = self::getValidByStructure($eStructure);
		}

		return $cProofAddress;

	}

	/**
	 * L'adresse qui porte ce code, expirée ou non : c'est à la réception de dire ce qu'elle fait d'une
	 * adresse expirée (E-1d).
	 */
	public static function getByCode(string $code): ProofAddress {

		$eProofAddress = new ProofAddress();

		ProofAddress::model()
			->select(ProofAddress::getSelection() + [
				'structure' => \structure\Structure::getSelection()
			])
			->whereCode($code)
			->get($eProofAddress);

		return $eProofAddress;

	}

	/**
	 * La partie lisible de l'adresse : le nom de la structure sans accents ni ponctuation, coupé à 30
	 * caractères sur une fin de mot (E-1b). Un nom sans aucune lettre n'en donne pas, l'adresse se
	 * réduit alors au code.
	 */
	public static function getName(string $structureName): ?string {

		$name = toFqn($structureName);

		if(preg_match('/[a-z]/', $name) !== 1) {
			return NULL;
		}

		if(strlen($name) <= self::NAME_LENGTH) {
			return $name;
		}

		// Le tiret qui suit le dernier mot entier compte : un mot qui finit au 30e caractère est gardé
		$cut = strrpos(substr($name, 0, self::NAME_LENGTH + 1), '-');

		// Un premier mot plus long que la limite se coupe en son milieu, faute de fin de mot
		return ($cut === FALSE) ? substr($name, 0, self::NAME_LENGTH) : substr($name, 0, $cut);

	}

	private static function getValidByStructure(\structure\Structure $eStructure, bool $forUpdate = FALSE): \Collection {

		if($forUpdate) {
			ProofAddress::model()->option('for-update');
		}

		return ProofAddress::model()
			->select(ProofAddress::getSelection())
			->whereStructure($eStructure)
			->whereExpiresAt('>', \Clock::datetime())
			->sort([
				'expiresAt' => SORT_ASC
			])
			->getCollection();

	}

	private static function needsRenewal(\Collection $cProofAddress): bool {

		return (
			$cProofAddress->empty() or
			$cProofAddress->last()['expiresAt'] <= self::getRenewalLimit()
		);

	}

	/**
	 * Deux onglets qui ouvrent la page au même moment créeraient chacun une adresse : la ligne de la
	 * structure se verrouille, puis les adresses se relisent et le besoin se rejuge sous ce verrou. Une
	 * lecture simple rendrait l'instantané de la transaction, d'où une adresse créée par l'autre onglet
	 * resterait absente.
	 */
	private static function renew(\structure\Structure $eStructure): void {

		ProofAddress::model()->beginTransaction();

			\structure\Structure::model()
				->select('id')
				->whereId($eStructure)
				->option('for-update')
				->get();

			$cProofAddress = self::getValidByStructure($eStructure, forUpdate: TRUE);

			if(self::needsRenewal($cProofAddress)) {

				$eStructure->expects(['name']);

				// L'adresse suivante prend la suite de la précédente, pas de l'instant où on la crée : les
				// 48 h de recouvrement ne raccourcissent pas l'année
				$from = $cProofAddress->empty() ? \Clock::datetime() : $cProofAddress->last()['expiresAt'];

				$eProofAddress = new ProofAddress([
					'structure' => $eStructure,
					'name' => self::getName($eStructure['name']),
					'code' => self::getNewCode(),
					'expiresAt' => date('Y-m-d H:i:s', strtotime($from.' + '.self::VALIDITY))
				]);

				self::create($eProofAddress);

			}

		ProofAddress::model()->commit();

	}

	/**
	 * Un code sorti de la structure cesse de valoir : l'échéance des adresses en cours nées avant
	 * `$createdBefore` est avancée à 48 h, et la suivante naît à la lecture d'après, comme au terme d'une
	 * année. Les 48 h sont le recouvrement que le produit laisse aux règles de transfert de la structure.
	 * Une adresse née après n'a pas pu sortir, d'où le seuil, qui rend aussi l'appel rejouable : l'adresse
	 * neuve n'est jamais avancée à son tour.
	 *
	 * Le verrou est celui de `renew()`, pour qu'une lecture qui renouvelle au même moment voie l'échéance
	 * avancée ou la sienne.
	 *
	 * @return int Le nombre d'adresses avancées
	 */
	public static function expire(\structure\Structure $eStructure, string $createdBefore): int {

		ProofAddress::model()->beginTransaction();

			\structure\Structure::model()
				->select('id')
				->whereId($eStructure)
				->option('for-update')
				->get();

			$expiresAt = self::getRenewalLimit();
			$cProofAddress = self::getExpirable($eStructure, $createdBefore, forUpdate: TRUE);

			foreach($cProofAddress as $eProofAddress) {

				$eProofAddress['expiresAt'] = $expiresAt;

				self::update($eProofAddress, ['expiresAt']);

			}

		ProofAddress::model()->commit();

		return $cProofAddress->count();

	}

	/**
	 * Les adresses que `expire()` avancerait, comptées sans rien écrire.
	 */
	public static function countExpirable(\structure\Structure $eStructure, string $createdBefore): int {

		return self::getExpirable($eStructure, $createdBefore)->count();

	}

	private static function getExpirable(\structure\Structure $eStructure, string $createdBefore, bool $forUpdate = FALSE): \Collection {

		$expiresAt = self::getRenewalLimit();

		return self::getValidByStructure($eStructure, $forUpdate)->find(fn(ProofAddress $eProofAddress) => (
			$eProofAddress['createdAt'] < $createdBefore and
			$eProofAddress['expiresAt'] > $expiresAt
		));

	}

	private static function getRenewalLimit(): string {

		return date('Y-m-d H:i:s', \Clock::shift('+'.self::RENEWAL_HOURS.' hours'));

	}

	/**
	 * Un code tiré au hasard parmi 32^8 : une collision n'arrive en pratique jamais, mais elle donnerait
	 * l'adresse d'une structure à une autre, d'où le tirage suivant plutôt qu'un échec.
	 */
	private static function getNewCode(): string {

		do {

			$code = '';

			for($position = 0; $position < self::CODE_LENGTH; $position++) {
				$code .= self::CODE_CHARACTERS[random_int(0, strlen(self::CODE_CHARACTERS) - 1)];
			}

		} while(ProofAddress::model()->whereCode($code)->exists());

		return $code;

	}

}
?>
