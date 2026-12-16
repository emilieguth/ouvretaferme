<?php
namespace invoicing;

/**
 * Qui donne chaque statut du référentiel, que la rangée « Facture électronique » écrit après « Par » et que les
 * étapes du suivi écrivent sous chaque badge (`EventUi::getStatusRole()`). Sans base : la facture est construite
 * à la main, sans tiers, et la structure connectée ne porte que son nom.
 * Lancement : dev/test package=invoicing file=StatusRole
 */
class StatusRoleTest extends \Test {

	/**
	 * Le rôle que la norme XP Z12-014 (annexe A, V1.3) donne à chaque statut sur une facture ordinaire, recopié et
	 * non lu dans `getStatusRole()` : deux statuts qui échangeraient leur rôle feraient échouer le test. NULL quand
	 * la norme ne désigne pas un auteur unique.
	 */
	private const ROLES = [
		InvoicingSetting::STATUS_SENT => EventUi::PLATEFORME_E,
		InvoicingSetting::STATUS_SENT_BY_PLATFORM => EventUi::PLATEFORME_E,
		InvoicingSetting::STATUS_API_UPLOADED => EventUi::PLATEFORME_E,
		InvoicingSetting::STATUS_API_VALIDATED => EventUi::PLATEFORME_E,
		InvoicingSetting::STATUS_API_RECEIVED => EventUi::PLATEFORME_E,
		InvoicingSetting::STATUS_API_SENT => EventUi::PLATEFORME_E,
		InvoicingSetting::STATUS_API_ACCEPTED => EventUi::PLATEFORME_E,
		InvoicingSetting::STATUS_API_REJECTED => EventUi::PLATEFORME_E,
		InvoicingSetting::STATUS_API_INVALID => EventUi::PLATEFORME_E,

		InvoicingSetting::STATUS_RECEIVED => EventUi::PLATEFORME_R,
		InvoicingSetting::STATUS_AVAILABLE => EventUi::PLATEFORME_R,
		InvoicingSetting::STATUS_ERROR => EventUi::PLATEFORME_R,

		InvoicingSetting::STATUS_CASHED => EventUi::SELLER,
		InvoicingSetting::STATUS_COMPLETED => EventUi::SELLER,
		InvoicingSetting::STATUS_ASK_FOR_DIRECT_PAYMENT => EventUi::SELLER,
		InvoicingSetting::STATUS_FACTORED => EventUi::SELLER,
		InvoicingSetting::STATUS_FACTORED_CONFIDENTIAL => EventUi::SELLER,
		InvoicingSetting::STATUS_CHANGE_PAYMENT_ACCOUNT => EventUi::SELLER,
		InvoicingSetting::STATUS_NOT_FACTORED => EventUi::SELLER,

		InvoicingSetting::STATUS_SUPPORTED => EventUi::BUYER,
		InvoicingSetting::STATUS_APPROVED => EventUi::BUYER,
		InvoicingSetting::STATUS_APPROVED_PARTIALLY => EventUi::BUYER,
		InvoicingSetting::STATUS_DISPUTE => EventUi::BUYER,
		InvoicingSetting::STATUS_SUSPENDED => EventUi::BUYER,
		InvoicingSetting::STATUS_REFUSED => EventUi::BUYER,
		InvoicingSetting::STATUS_PAYMENT_SENT => EventUi::BUYER,

		// Le même code pour un rejet à l'émission et en réception
		InvoicingSetting::STATUS_REJECTED_BY_PLATFORM => NULL,
		// Posée par le vendeur ou par l'acheteur
		InvoicingSetting::STATUS_CANCELED => NULL,
		// Transmis par une plateforme, sans dire laquelle
		InvoicingSetting::STATUS_INADMISSIBLE => NULL,
		// Posé par un mandataire que la facture ne nomme pas
		InvoicingSetting::STATUS_REVIEWED => NULL,
	];

	/**
	 * Par réflexion et non par une liste recopiée : un statut ajouté au produit demain entre dans le test, et doit
	 * dire qui le donne.
	 */
	private function getStatuses(): array {

		$statuses = [];

		foreach(new \ReflectionClass(InvoicingSetting::class)->getConstants() as $name => $value) {
			if(str_starts_with($name, 'STATUS_')) {
				$statuses[] = $value;
			}
		}

		return $statuses;

	}

	public function testEveryStatusHasRole(): void {

		$statuses = $this->getStatuses();
		$statusesDeclared = array_keys(self::ROLES);
		sort($statuses);
		sort($statusesDeclared);

		$this->assertEquals($statuses, $statusesDeclared, 'chaque statut du produit dit qui le donne');

		foreach(self::ROLES as $status => $role) {
			$this->assertEquals($role, new EventUi()->getStatusRole($status), 'rôle du statut '.$status);
		}

		$this->assertEquals(NULL, new EventUi()->getStatusRole('fr:999'), 'un statut inconnu du produit n\'a pas d\'auteur');

	}

	/**
	 * La rangée nomme un auteur là où la norme en désigne un, et aucun ailleurs, dans les deux sens.
	 */
	public function testAuthorFollowsRole(): void {

		$this->setStructure();

		foreach([Invoicing::OUT, Invoicing::IN] as $direction) {

			$eInvoicing = $this->getInvoicing($direction, NULL);

			foreach(self::ROLES as $status => $role) {

				$author = new EventUi()->getStatusAuthor($status, $eInvoicing);

				if($role === NULL) {
					$this->assertEquals('', $author, 'auteur nommé pour '.$status);
					$this->assertEquals('', new EventUi()->getStatusDetails($status, $eInvoicing, [])[1], 'auteur nommé dans les étapes pour '.$status);
				} else {
					$this->assertTrue($author !== '', 'auteur absent pour '.$status);
				}

			}

		}

	}

	/**
	 * En autofacturation, la norme inverse les statuts de traitement et pas ceux du règlement : la rangée ne nomme
	 * aucun auteur, refus compris. Les étapes gardent le leur.
	 */
	public function testSelfBilledHasNoAuthor(): void {

		$this->setStructure();

		$type = InvoicingSetting::SELF_BILLED_TYPE_CODES[0];

		foreach([Invoicing::OUT, Invoicing::IN] as $direction) {

			$eInvoicing = $this->getInvoicing($direction, $type);

			$this->assertTrue($eInvoicing->isSelfBilled());

			foreach(self::ROLES as $status => $role) {

				$this->assertEquals('', new EventUi()->getStatusAuthor($status, $eInvoicing), 'autofacture : auteur nommé pour '.$status);

				if($role !== NULL) {
					$this->assertTrue(new EventUi()->getStatusDetails($status, $eInvoicing, [])[1] !== '', 'autofacture : étape sans auteur pour '.$status);
				}

			}

		}

	}

	/**
	 * Ce qui prolonge la précision ne se colle à l'auteur que par une virgule, et seulement quand il y a un auteur :
	 * sans lui, la précision commençait par « , » (contrat de `InvoicingUi::getPlatformStatus()`).
	 */
	public function testAfterIsSeparatedFromAuthor(): void {

		$this->setStructure();

		$after = 'APRES';

		$eInvoicing = $this->getInvoicing(Invoicing::OUT, NULL);

		$eInvoicing['pdpStatus'] = InvoicingSetting::STATUS_REFUSED;
		$this->assertTrue(str_contains(InvoicingUi::getPlatformStatus($eInvoicing, $after), ', '.$after), 'virgule absente après l\'auteur');

		$eInvoicing['pdpStatus'] = InvoicingSetting::STATUS_REJECTED_BY_PLATFORM;
		$h = InvoicingUi::getPlatformStatus($eInvoicing, $after);
		$this->assertTrue(str_contains($h, $after), 'précision perdue sans auteur');
		$this->assertFalse(str_contains($h, ','), 'virgule sans auteur');

		$eInvoicing['pdpStatus'] = InvoicingSetting::STATUS_REFUSED;
		$this->assertFalse(str_contains(InvoicingUi::getPlatformStatus($eInvoicing), ','), 'virgule sans rien après l\'auteur');

	}

	/**
	 * Chaque étape porte un libellé entier. Le visa rendait une chaîne là où les autres statuts rendent une paire
	 * libellé et auteur, et ses étapes s'écrivaient « V » puis « i ».
	 */
	public function testEveryStepHasLabel(): void {

		$this->setStructure();

		foreach([Invoicing::OUT, Invoicing::IN] as $direction) {

			$eInvoicing = $this->getInvoicing($direction, NULL);

			foreach([...$this->getStatuses(), 'fr:999'] as $status) {

				[$label, $who] = new EventUi()->getStatusDetails($status, $eInvoicing, []);

				$this->assertTrue(mb_strlen($label) > 1, 'libellé tronqué pour '.$status.' : '.$label);

				if(new EventUi()->getStatusRole($status) !== NULL) {
					$this->assertTrue($who !== '', 'auteur vide pour '.$status);
				}

			}

		}

	}

	private function setStructure(): void {

		// Un identifiant qu'aucune structure ne porte : seul son nom est lu, pour nommer la structure qui agit
		\structure\Structure::setConnected(new \structure\Structure(['id' => PHP_INT_MAX, 'name' => 'Structure de test']));

	}

	private function getInvoicing(string $direction, ?int $type): Invoicing {

		return new Invoicing([
			'direction' => $direction,
			'type' => $type,
			// Une facture qui reste à régler : le règlement reçu montre alors son montant
			'priceIncludingVat' => 100.0,
			'amountDueForPayment' => 100.0,
			'buyer' => new \thirdParty\ThirdParty(),
			'seller' => new \thirdParty\ThirdParty(),
			'pdpStatus' => NULL,
		]);

	}

}
