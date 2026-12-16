<?php
namespace amap;

/**
 * L'accusé de souscription et sa copie au producteur (lot G3, morceau 3).
 *
 * Ce qui s'y prouve :
 * 1. l'accusé part à l'adhérent qui a une adresse, toujours, et la copie au producteur seulement
 *    quand il l'a demandée ;
 * 2. l'accusé porte les chiffres de la fiche, aucun échéancier, et lie la fiche au lieu de joindre
 *    le document, le lien ne paraissant que pour un adhérent qui a un compte ;
 * 3. la copie nomme l'adhérent, mène à la fiche du producteur et dit où l'éteindre ;
 * 4. le producteur allume la copie depuis son panneau, éteinte par défaut.
 *
 * Les courriels ne se lisent pas dans `mailEmail` : `SendLib::send()` n'y écrit rien en dev pour une
 * adresse hors de `MailSetting::$devSendOnly`. L'envoi se mesure par ce que rend `notifySigned()`, le
 * contenu par le rendu de `MailUi`.
 *
 * Lancement : dev/test package=amap file=SubscriptionAcknowledgement
 */
class SubscriptionAcknowledgementTest extends SubscriptionFixtureTest {

	public function testTheMemberIsAlwaysAcknowledgedAndTheProducerOnlyOnRequest(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene();

		$eSubscriptionSilent = $this->engage($eStructureAmap, $eContract, $this->customer($eStructureAmap, 'Ida'), $eProduct, $ePoint, $cDistribution);
		$eSubscription = $this->engage($eStructureAmap, $eContract, $this->addressed($this->customer($eStructureAmap, 'Jules')), $eProduct, $ePoint, $cDistribution);

		$this->assertFalse($this->producer($eContract)['emailSubscription'], 'la copie au producteur n\'est pas éteinte par défaut');

		$this->assertEquals(0, SubscriptionLib::notifySigned($eSubscriptionSilent), 'un accusé part vers un adhérent sans adresse');
		$this->assertEquals(1, SubscriptionLib::notifySigned($eSubscription), 'l\'accusé ne part pas, ou la copie part sans avoir été demandée');

		$this->copy($eContract, TRUE);

		$this->assertEquals(1, SubscriptionLib::notifySigned($eSubscriptionSilent), 'la copie au producteur ne part pas pour un adhérent sans adresse');
		$this->assertEquals(2, SubscriptionLib::notifySigned($eSubscription), 'la copie demandée ne part pas avec l\'accusé');

	}

	public function testTheAcknowledgementCarriesTheRecordFiguresAndLinksTheRecord(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene();

		// Écrit sans `build()` (dispense des tests, CLAUDE.md) : le décor veut un nom qui porte des
		// caractères à encoder, ce que le schéma du nom accepte de toute façon.
		$this->tune($eContract, ['name' => 'Légumes <bio> & Cie']);

		$eSubscriptionAccount = $this->engage($eStructureAmap, $eContract, $this->addressed($this->customer($eStructureAmap, 'Katia', $this->getUser($this->userEmployee))), $eProduct, $ePoint, $cDistribution);
		$eSubscriptionNoAccount = $this->engage($eStructureAmap, $eContract, $this->addressed($this->customer($eStructureAmap, 'Léon')), $eProduct, $ePoint, $cDistribution);

		$eSubscription = SubscriptionLib::getForMail($eSubscriptionAccount);

		[$subject, $text, $html] = MailUi::getSubscriptionSignedMail($eSubscription);

		$this->assertTrue(str_contains($subject, 'Légumes <bio> & Cie'), 'l\'objet ne nomme pas le contrat');
		$this->assertTrue(str_contains($html, encode('Légumes <bio> & Cie')), 'le nom du contrat n\'est pas encodé dans l\'accusé');
		$this->assertFalse(str_contains($html, 'Légumes <bio>'), 'le nom du contrat sort en HTML brut');

		$amount = \util\TextUi::money($eSubscription['amount']);
		$record = $this->subscriptionRecord(SubscriptionLib::getById($eSubscriptionAccount['id']), FALSE);

		$this->assertTrue(str_contains($record, $amount), 'la fiche ne montre pas le montant, le contrôle ne mesure rien');
		$this->assertTrue(str_contains($html, $amount), 'l\'accusé ne porte pas le montant de la fiche');

		$this->assertFalse(str_contains($html.$text, 'chéance'), 'l\'accusé porte un échéancier');

		$url = \Lime::getUrl().SubscriptionUi::urlSubscription($eStructureAmap, $eSubscription);

		$this->assertTrue(str_contains($html, 'Voir ma souscription') and str_contains($html, encode($url)), 'l\'accusé d\'un adhérent avec compte ne mène pas à sa fiche');
		$this->assertTrue(str_contains($text, $url), 'le corps texte de l\'accusé ne porte pas l\'adresse de la fiche');

		[, $text, $html] = MailUi::getSubscriptionSignedMail(SubscriptionLib::getForMail($eSubscriptionNoAccount));

		$this->assertFalse(str_contains($html, 'Voir ma souscription'), 'l\'accusé d\'un adhérent sans compte mène à une fiche qu\'il ne peut pas ouvrir');
		$this->assertTrue(str_contains($text, 'répondez à cet e-mail'), 'l\'accusé d\'un adhérent sans compte ne dit pas comment obtenir le document');

	}

	public function testTheCopyNamesTheMemberAndWhereToStopIt(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene();

		$eSubscription = $this->engage($eStructureAmap, $eContract, $this->customer($eStructureAmap, 'Maud'), $eProduct, $ePoint, $cDistribution);
		$eSubscription = SubscriptionLib::getForMail($eSubscription);

		$eProducer = $eSubscription['contract']['producer'];
		$eStructureProducer = $eProducer['producer'];

		[$subject, $text, $html] = MailUi::getSubscriptionSignedCopyMail($eSubscription);

		$this->assertTrue(str_contains($subject, $eSubscription['customer']->getName()), 'l\'objet de la copie ne nomme pas l\'adhérent');
		$this->assertTrue(str_contains($text, \Lime::getUrl().SubscriptionUi::url($eStructureProducer, $eSubscription)), 'la copie ne mène pas à la fiche du producteur');
		$this->assertTrue(str_contains($html, encode(\Lime::getUrl().ProducerUi::urlDelivery($eStructureProducer, $eProducer))), 'la copie ne dit pas où l\'éteindre');
		$this->assertTrue(str_contains($html, \util\TextUi::money($eSubscription['amount'])), 'la copie ne porte pas le montant');

	}

	public function testTheProducerTurnsTheCopyOnFromItsPanel(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[, $eContract] = $this->scene();

		$eProducer = $this->producer($eContract);

		$this->connect($this->userProducer);

		$this->assertEquals([\ViewAction::class, NULL], $this->executePage('amap/producer:doUpdateEmail', ['id' => $eProducer['id'], 'emailSubscription' => '1']), 'le producteur n\'allume pas la copie');
		$this->assertTrue($this->producer($eContract)['emailSubscription'], 'la copie allumée n\'est pas écrite');

		$this->assertEquals([\ViewAction::class, NULL], $this->executePage('amap/producer:doUpdateEmail', ['id' => $eProducer['id'], 'emailSubscription' => '0']), 'le producteur n\'éteint pas la copie');
		$this->assertFalse($this->producer($eContract)['emailSubscription'], 'la copie éteinte n\'est pas écrite');

	}

	/**
	 * Une adresse hors de `MailSetting::$devSendOnly`, pour que rien ne parte pour de vrai.
	 *
	 * Écrite sans `build()` (dispense des tests, CLAUDE.md) : une adresse de forme valide, que le
	 * schéma accepterait de toute façon. `oldEmail` est posé à la main parce que c'est l'étape
	 * `email.save` du build qui le pose en mise à jour, et que `CustomerLib::update()` le lit pour
	 * synchroniser les contacts (`ContactLib::synchronizeCustomerEmail()`, même geste que `Customer.t.php`).
	 */
	private function addressed(\selling\Customer $eCustomer): \selling\Customer {

		$eCustomer = \selling\CustomerLib::getById($eCustomer['id']);
		$eCustomer['oldEmail'] = $eCustomer['email'];
		$eCustomer['email'] = 'zztest+g3-'.$eCustomer['id'].'@example.org';
		\selling\CustomerLib::update($eCustomer, ['email']);

		return \selling\CustomerLib::getById($eCustomer['id']);

	}

	/**
	 * Écrite sans `build()` (dispense des tests, CLAUDE.md) : un booléen que le schéma accepte, posé
	 * pour éprouver l'envoi et non le panneau, qui a son propre test.
	 */
	private function copy(Contract $eContract, bool $emailSubscription): void {

		$eProducer = $this->producer($eContract);
		$eProducer['emailSubscription'] = $emailSubscription;

		ProducerLib::update($eProducer, ['emailSubscription']);

	}

}
?>
