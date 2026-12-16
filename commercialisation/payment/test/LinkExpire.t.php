<?php
namespace payment;

/**
 * Un lien de paiement actif expire le lendemain de sa date de validité.
 *
 * Un lien Stripe n'a pas d'échéance : la date choisie par le producteur n'existait que chez nous, et le
 * client pouvait payer un lien échu (la 106 le 08/10, par un lien échu le 31/08). `LinkLib::expireAll()`,
 * appelée chaque nuit par `payment/cron/linkExpire`, passe ces liens au statut « Expiré ».
 *
 * `expireAll()` balaie tout le parc : l'horloge est figée en 2025, avant toute échéance de la copie de
 * dev, et le test prouve qu'aucun autre lien actif n'est échu à cette date avant de s'en servir. F1 n'a pas
 * de compte Stripe, donc l'expiration ne s'écrit que chez nous, sans appel.
 *
 * Lancement : dev/test package=payment file=LinkExpire
 */
class LinkExpireTest extends \dev\TransactionTest {

	private const STRUCTURE = \structure\FixtureLib::F1;

	protected function getTransactionModel(): \ModuleModel {
		return new LinkModel();
	}

	private function createLink(string $validUntil, string $status): Link {

		$eStructure = \structure\StructureLib::getById(self::STRUCTURE);

		$eLink = new Link([
			'source' => Link::WALLET,
			'customer' => new \selling\Customer(),
			'structure' => $eStructure,
			'amountIncludingVat' => 12.50,
			'paymentLinkId' => 'plink_zzTest'.uniqid(),
			'validUntil' => $validUntil,
			'status' => $status,
		]);

		// Posé par le modèle : LinkLib::create() crée le lien chez Stripe et refuse une date passée, ce qu'un
		// décor n'a pas à faire pour éprouver ce que l'expiration en fait
		Link::model()->insert($eLink);

		return $eLink;

	}

	private static function getStatus(Link $eLink): string {

		return Link::model()
			->select('status')
			->whereId($eLink['id'])
			->get()['status'];

	}

	public function testExpireAll(): void {

		$this->setClock('2025-01-02 00:05:00');

		$this->assertEquals(
			0,
			Link::model()->whereStatus(Link::ACTIVE)->whereValidUntil('<', \Clock::date())->count(),
			'aucun lien actif de la copie de dev n\'est échu au 02/01/2025, le balayage ne touche que le décor'
		);

		$eLinkExpired = $this->createLink('2025-01-01', Link::ACTIVE);
		$eLinkToday = $this->createLink('2025-01-02', Link::ACTIVE);
		$eLinkPaid = $this->createLink('2025-01-01', Link::PAID);

		LinkLib::expireAll();

		$this->assertEquals(Link::EXPIRED, self::getStatus($eLinkExpired), 'un lien échu la veille expire');
		$this->assertEquals(Link::ACTIVE, self::getStatus($eLinkToday), 'un lien vaut jusqu\'à la fin de sa date');
		$this->assertEquals(Link::PAID, self::getStatus($eLinkPaid), 'un lien payé reste payé');

	}

}
?>
