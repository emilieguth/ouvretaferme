<?php
namespace payment;

/**
 * Le règlement d'un mouvement de cagnotte survit-il au `build()` ?
 *
 * `Wallet::properties()` ne reçoit aucun champ `payment` du formulaire : elle fabrique l'élément
 * `Payment` à partir de `method` et `paidAt`, postés à plat. L'étape doit donc rendre la valeur, et
 * non la poser sur l'élément, sans quoi le `set` du cadriciel écrase la propriété avec l'élément
 * vide que le cast produit pour un champ absent.
 *
 * Cas vu en production le 2026-09-12, sur `payment/wallet:doCreate` : « Property payment[method,
 * paidAt] of Element payment\Wallet is not set », levé par `WalletLib::create()` alors que le POST
 * portait bien les deux champs. Né de la migration des `build()` vers `properties()` la veille
 * (a132a3d60), qui a traduit un `setCallback('payment', …)` — la chaîne entière remplacée, `set`
 * compris — en un `addAfterCheck()`, qui s'insère avant lui.
 *
 * Lancement : dev/test package=payment file=WalletBuild
 */
class WalletBuildTest extends \dev\TransactionTest {

	/**
	 * F1, du décor, qui propose des modes de règlement pour la cagnotte. Le client et sa cagnotte
	 * ouverte sont posés par chaque méthode, dans la transaction de `TransactionTest`. La cagnotte est
	 * ouverte comme en production, où aucun crédit ne vise une cagnotte fermée : le cas éprouvé reste
	 * le sien, quelle que soit la part du client que `build()` consulte.
	 */
	private const STRUCTURE = \structure\FixtureLib::F1;

	protected function getTransactionModel(): \ModuleModel {
		return new \selling\CustomerModel();
	}

	private function getWallet(string $source): Wallet {

		$eStructure = \structure\StructureLib::getById(self::STRUCTURE);

		$eCustomer = new \selling\Customer([
			'structure' => $eStructure,
			'user' => new \user\User()
		]);

		$fw = new \FailWatch();

		// Le formulaire « Ajouter un client », construit comme son doCreate (forme de structure/test/InviteApi).
		$eCustomer->build(['category', 'firstName', 'lastName', 'email', 'deliveryCountry', 'invoiceCountry'], [
			'category' => \selling\Customer::PRIVATE,
			'firstName' => 'Cagnotte',
			'lastName' => 'zzTest '.uniqid(),
			'email' => '',
			'deliveryCountry' => $eStructure['legalCountry']['id'],
			'invoiceCountry' => $eStructure['legalCountry']['id']
		], new \PropertyList('create'));

		$fw->validate(onKo: fn(\FailWatch $fw) => throw new \Exception('client refusé : '.json_encode($fw->get())));

		\selling\CustomerLib::create($eCustomer);

		WalletLib::enable($eCustomer, 0.0);

		return new Wallet([
			'customer' => \selling\CustomerLib::getById($eCustomer['id']),
			'structure' => $eStructure,
			'source' => $source,
			'createdAt' => \Clock::datetime()
		]);

	}

	/**
	 * Un crédit par règlement porte-t-il son mode et sa date après construction ?
	 *
	 * C'est exactement ce que `WalletLib::create()` exige de l'élément, et ce qui manquait.
	 */
	public function testPaymentIsBuiltFromFlatFields(): void {

		$eWallet = $this->getWallet(Wallet::IN_PAYMENT);

		if($this->assertTrue($eWallet['customer']->notEmpty(), 'le client posé sur la structure '.self::STRUCTURE.' existe') === FALSE) {
			return;
		}

		$cMethod = MethodLib::getForWallet($eWallet['structure']);

		if($this->assertTrue($cMethod->notEmpty(), 'la structure '.self::STRUCTURE.' propose au moins un mode de règlement pour la cagnotte') === FALSE) {
			return;
		}

		$eMethod = $cMethod->first();

		$eWallet->build(WalletLib::getPropertiesCreate()($eWallet), [
			'amount' => '28.80',
			'description' => '',
			'method' => (string)$eMethod['id'],
			'paidAt' => \Clock::date()
		], new \PropertyList('create'));

		$this->assertTrue($eWallet['payment']->notEmpty(), 'le règlement est construit');
		$this->assertEquals($eMethod['id'], $eWallet['payment']['method']['id'] ?? NULL, 'le règlement porte le mode posté');
		$this->assertEquals(\Clock::date(), $eWallet['payment']['paidAt'] ?? NULL, 'le règlement porte la date postée');

		$eWallet->expects(['payment' => ['method', 'paidAt']]);

		$this->assertPass();

	}

	/**
	 * Un crédit de cagnotte est saisi : il ne se règle pas par carte en ligne, que seul l'encaissement Stripe pose.
	 */
	public function testOnlineMethodIsRefused(): void {

		$eWallet = $this->getWallet(Wallet::IN_PAYMENT);

		if($this->assertTrue($eWallet['customer']->notEmpty(), 'le client posé sur la structure '.self::STRUCTURE.' existe') === FALSE) {
			return;
		}

		$eMethodOnline = MethodLib::getByFqn($eWallet['structure'], MethodLib::ONLINE_CARD);

		if($this->assertTrue($eMethodOnline->notEmpty(), 'la structure '.self::STRUCTURE.' a un mode de carte en ligne') === FALSE) {
			return;
		}

		$this->assertFalse(MethodLib::getForWallet($eWallet['structure'])->offsetExists($eMethodOnline['id']), 'la carte en ligne est proposée pour la cagnotte');

		$fw = new \FailWatch();

		$eWallet->build(WalletLib::getPropertiesCreate()($eWallet), [
			'amount' => '28.80',
			'description' => '',
			'method' => (string)$eMethodOnline['id'],
			'paidAt' => \Clock::date()
		], new \PropertyList('create'));

		$this->assertEquals(['Payment::method.allowed'], array_column($fw->get(), 1), 'un crédit par carte en ligne n\'est pas refusé');

	}

	/**
	 * Une source qui ne demande pas de règlement n'en fabrique pas.
	 *
	 * L'étape rend la main sans toucher à la valeur, et la propriété reste vide : c'est ce que la
	 * colonne nullable attend, et `WalletLib::create()` n'exige rien de plus pour ces sources.
	 */
	public function testManualSourceBuildsNoPayment(): void {

		$eWallet = $this->getWallet(Wallet::IN_MANUAL);

		$eWallet->build(WalletLib::getPropertiesCreate()($eWallet), [
			'amount' => '12.00',
			'description' => ''
		], new \PropertyList('create'));

		$this->assertTrue(($eWallet['payment'] ?? new Payment())->empty(), "un crédit manuel n'a pas de règlement");

	}

}
?>
