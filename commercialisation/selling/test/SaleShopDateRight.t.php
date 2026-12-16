<?php
namespace selling;

/**
 * Le droit de vendre sur une date de boutique, sorti de `build()` (lot selling-droit, arbitré
 * le 02/10/2026 : le cron des ventes d'AMAP n'agit au nom de personne).
 *
 * L'étape `shopDate.type` de `Sale::properties()` ne juge plus que l'état de la date, par
 * `\shop\Date::acceptSaleBy()` : sur une boutique partagée, la structure de la vente n'est pas celle
 * de la boutique et elle est dans le partage ; sur une boutique non partagée, la date est à elle. Le
 * droit du membre connecté passe par `SaleLib::getShopDateForCreate()`, que chaque chemin web qui
 * pose une date appelle avant `build()`.
 *
 * Ce qui s'y prouve :
 * 1. hors connexion, `build()` accepte la date pour un producteur du partage, et refuse toujours une
 *    vente en double sur la même date ;
 * 2. hors connexion, `build()` refuse une structure absente du partage : l'état n'a pas quitté
 *    `build()` avec le droit ;
 * 3. les quatre chemins web qui posent une date refusent un membre d'une structure absente du
 *    partage par une `NotAction`, avant `build()` : la date d'une boutique où la structure ne participe
 *    pas est introuvable (`NotExpectedAction`), le droit refusé ailleurs (`NotAllowedAction`). Sans
 *    l'appel, le refus viendrait de `build()` sous forme de `FailAction` : c'est ce qui distingue un
 *    chemin qui vérifie la date d'un chemin qui s'en remet à l'état ;
 * 4. l'API ne construit jamais la date, donc n'a jamais fait tourner l'étape.
 *
 * Décor : `\amap\SubscriptionFixtureTest`, dont la boutique du collectif est partagée. Le producteur
 * de la scène (`structureFirst`) y est ; `structureSecond`, que possède le même utilisateur, n'y est
 * pas. Ce membre a donc tous les droits de vente de ses deux structures, et seul le partage le sépare
 * de la boutique.
 *
 * ⚠️ `\shop\ShareLib::match()` mémoïse dans une propriété statique qui vit tout le fichier de tests :
 * une méthode qui lit le partage le vide d'abord (`clearCache()`), sinon elle lirait ce qu'une méthode
 * précédente y a laissé, et la transaction annulée n'y change rien.
 *
 * Lancement : dev/test package=selling file=SaleShopDateRight
 */
class SaleShopDateRightTest extends \amap\SubscriptionFixtureTest {

	public function testOfflineBuildAcceptsAProducerOfTheShare(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[, , , $ePoint, $cDistribution] = $this->scene();

		$eStructure = $this->getStructure($this->structureFirst);
		$eDistribution = $this->nth($cDistribution, 0);
		$eCustomer = $this->customer($eStructure, 'Noé');

		\user\ConnectionLib::setOnline(new \user\User());

		$fw = new \FailWatch();

		$eSale = $this->build($eStructure, $eCustomer, $ePoint, $eDistribution);

		$this->assertTrue($fw->ok(), 'hors connexion, build() refuse la date à un producteur du partage : '.implode(', ', array_column($fw->get(), 1)));

		$this->inStructure($eStructure, fn() => SaleLib::create($eSale));

		$fw = new \FailWatch();

		$this->build($eStructure, $eCustomer, $ePoint, $eDistribution);

		$this->assertTrue($fw->has('Sale::shopDate.existing'), 'build() accepte une seconde vente du même client sur la même date');

	}

	public function testOfflineBuildRefusesAStructureOutsideTheShare(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, , , $ePoint, $cDistribution] = $this->scene();

		$eStructure = $this->getStructure($this->structureSecond);

		$this->assertOutsideTheShare($eStructureAmap, $eStructure);

		$eCustomer = $this->customer($eStructure, 'Lou');

		\user\ConnectionLib::setOnline(new \user\User());

		$fw = new \FailWatch();

		$this->build($eStructure, $eCustomer, $ePoint, $this->nth($cDistribution, 0));

		$this->assertTrue($fw->has('Sale::shopDate.type'), 'hors connexion, build() accepte la date à une structure absente du partage');

	}

	public function testCreateRefusesTheRightBeforeBuild(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, , , , $cDistribution] = $this->scene();

		$eStructure = $this->verify($this->getStructure($this->structureSecond));

		$this->assertOutsideTheShare($eStructureAmap, $eStructure);

		$eCustomer = $this->customer($eStructure, 'Lou');

		$this->connect($this->userProducer);

		[$action] = $this->executePage('selling/sale:doCreate', [
			'structure' => $eStructure['id'],
			'customer' => $eCustomer['id'],
			'shopDate' => $this->nth($cDistribution, 0)['shopDate']['id']
		]);

		$this->assertTrue(is_a($action, \NotAction::class, TRUE), 'la création d\'une vente ne vérifie pas le droit sur la date avant build() : '.$action);

	}

	public function testCreateCollectionRefusesTheRightBeforeBuild(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, , , , $cDistribution] = $this->scene();

		$eStructure = $this->verify($this->getStructure($this->structureSecond));

		$this->assertOutsideTheShare($eStructureAmap, $eStructure);

		$eCustomer = $this->customer($eStructure, 'Lou');

		$this->connect($this->userProducer);

		[$action] = $this->executePage('selling/sale:doCreateCollection', [
			'structure' => $eStructure['id'],
			'customers' => [$eCustomer['id']],
			'shopDate' => $this->nth($cDistribution, 0)['shopDate']['id']
		]);

		$this->assertTrue(is_a($action, \NotAction::class, TRUE), 'la création groupée ne vérifie pas le droit sur la date avant build() : '.$action);

	}

	public function testAssociateShopRefusesTheRightBeforeBuild(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, , , , $cDistribution] = $this->scene();

		$eStructure = $this->verify($this->getStructure($this->structureSecond));

		$this->assertOutsideTheShare($eStructureAmap, $eStructure);

		$eCustomer = $this->customer($eStructure, 'Lou');

		$this->connect($this->userProducer);

		// Une vente confirmée et sans boutique, que le producteur rattache ensuite à une date : c'est
		// l'état que `acceptAssociateShop()` demande, un brouillon n'y étant pas admis.
		$eSale = new Sale([
			'structure' => $eStructure,
			'profile' => Sale::SALE
		]);

		$fw = new \FailWatch();

		$this->inStructure($eStructure, fn() => $eSale->build(SaleLib::getPropertiesCreate()($eSale), [
			'customer' => $eCustomer['id'],
			'deliveredAt' => \Clock::date(),
			'preparationStatus' => Sale::CONFIRMED
		], new \PropertyList('create')));

		$fw->validate(onKo: fn(\FailWatch $fw) => throw new \Exception('vente refusée : '.json_encode($fw->get())));

		$this->inStructure($eStructure, fn() => SaleLib::create($eSale));

		[$action] = $this->executePage('selling/sale:doAssociateShop', [
			'id' => $eSale['id'],
			'shopDate' => $this->nth($cDistribution, 0)['shopDate']['id']
		]);

		$this->assertTrue(is_a($action, \NotAction::class, TRUE), 'le rattachement d\'une vente à une date ne vérifie pas le droit avant build() : '.$action);

	}

	public function testAmapCreateSalesRefusesTheRightBeforeBuild(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene();

		$eProducer = $this->producer($eContract);
		$eStructure = $this->getStructure($this->structureFirst);

		$this->engage($eStructureAmap, $eContract, $this->customer($eStructureAmap, 'Noé'), $eProduct, $ePoint, $cDistribution);

		// Retiré du partage par le chemin du produit, le rattachement restant actif : la page le laisse
		// passer, et seul le droit sur la date peut encore le refuser.
		\shop\ShopLib::leaveShared($this->shop($eStructureAmap), $eStructure);

		$this->assertOutsideTheShare($eStructureAmap, $eStructure);

		$this->connect($this->userProducer);

		[$action] = $this->executePage('amap/index:doCreateSales', [
			'id' => $eStructure['id'],
			'producer' => $eProducer['id'],
			'distribution' => $this->nth($cDistribution, 0)['id']
		]);

		$this->assertTrue(is_a($action, \NotAction::class, TRUE), 'le geste « Créer les ventes » ne vérifie pas le droit sur la date avant build() : '.$action);

		// Le retrait est annulé avec la transaction, mais pas ce que `ShareLib::match()` en a mémoïsé
		// dans sa propriété statique : sans cet oubli, tous les tests lancés après celui-ci verraient la
		// structure hors du partage.
		\shop\ShareLib::clearCache($this->shop($eStructureAmap));

	}

	public function testTheApiNeverBuildsTheShopDate(): void {

		foreach([Sale::SALE, Sale::MARKET] as $profile) {

			$eSale = new Sale(['profile' => $profile]);

			$this->assertFalse(
				in_array('shopDate', SaleLib::getPropertiesCreate('api')($eSale), TRUE),
				'l\'API construit la date de boutique d\'une vente '.$profile
			);

		}

	}

	/** La vente telle qu'amap la construit, sur la date et le point du collectif. */
	private function build(\structure\Structure $eStructure, Customer $eCustomer, \shop\Point $ePoint, \amap\Distribution $eDistribution): Sale {

		$eSale = new Sale([
			'structure' => $eStructure,
			'profile' => Sale::SALE,
			'shopPoint' => $ePoint
		]);

		// Sous la structure de la vente, comme la tâche des ventes d'AMAP qui l'ouvre avant de construire
		$this->inStructure($eStructure, fn() => $eSale->build(SaleLib::getPropertiesCreate()($eSale), [
			'customer' => $eCustomer['id'],
			'shopDate' => $eDistribution['shopDate']['id'],
			'deliveredAt' => $this->getDeliveryDate($eDistribution),
			'preparationStatus' => Sale::CONFIRMED
		], new \PropertyList('create')));

		return $eSale;

	}

	/**
	 * La structure de la vente, au pays vérifié par le chemin du formulaire administratif.
	 *
	 * Les trois chemins de vente passent `validateVerified()` avant la date : une structure légale au
	 * pays non vérifié y est refusée par `structure\Structure::notVerified`, et le test éprouverait
	 * cette garde au lieu du droit. Le chemin AMAP ne la passe pas, d'où l'appel réservé aux trois
	 * autres. L'écriture vit dans la transaction de la méthode, que le lanceur annule.
	 */
	private function verify(\structure\Structure $eStructure): \structure\Structure {

		$fw = new \FailWatch();

		$eStructure->build(['legalCountry', 'verifiedCountry'], [
			'legalCountry' => $eStructure['legalCountry']['id'],
			'verifiedCountry' => 1
		], new \PropertyList('update'));

		$fw->validate(onKo: fn(\FailWatch $fw) => throw new \Exception('pays de la structure refusé : '.json_encode($fw->get())));

		\structure\StructureLib::update($eStructure, ['legalCountry', 'verifiedCountry']);

		return $this->getStructure($eStructure['id']);

	}

	/**
	 * Le test ne prouve rien si la structure est dans le partage : la base de dev vit d'un lancement à
	 * l'autre, et une recette a pu l'y mettre. Le cache s'oublie avant, pour lire la base.
	 */
	private function assertOutsideTheShare(\structure\Structure $eStructureAmap, \structure\Structure $eStructure): void {

		$eShop = $this->shop($eStructureAmap);

		\shop\ShareLib::clearCache($eShop);

		$this->assertFalse(\shop\ShareLib::match($eShop, $eStructure), 'la structure du test est dans le partage de la boutique du collectif');

	}

}
?>
