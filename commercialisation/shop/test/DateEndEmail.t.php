<?php
namespace shop;

/**
 * Le mail de fin des commandes, DateLib::end(), part du cron `cron/delivery:email`. L'adresse d'une
 * boutique est facultative (`email: ?email`), et une boutique qui n'en a pas écrit à l'adresse légale
 * de sa structure, qu'elle soit collective ou non. Une boutique collective sans adresse faisait lever
 * le cron sur un `NULL` passé à `sendEndEmail()`, et les créneaux suivants de la même passe
 * n'étaient pas traités.
 *
 * La date d'une AMAP ne passe pas par end() : amap annonce la fin des commandes à chaque producteur
 * à la plus tardive de ses fermetures, puis à l'AMAP à la dernière fermeture de la date
 * (`\amap\SaleLib::createDueByDistributions()`). end() la laisse sans marque ni e-mail, et la même date
 * sous une structure qui n'est pas une AMAP repart par end().
 *
 * Isolation : une transaction par méthode, annulée en tearDown(). end() parcourt toute la base : les
 * créneaux que la dev emprunte à la production et que le cron n'a pas encore traités sont marqués
 * traités dans la transaction, pour qu'end() ne leur écrive pas.
 *
 * Lancement : dev/test package=shop file=DateEndEmail
 */
class DateEndEmailTest extends \dev\ApiTest {

	private array $devSendOnly = [];

	protected function getTransactionModel(): \ModuleModel {
		return new DateModel();
	}

	public function setUp(): void {

		parent::setUp();

		// Aucun mail ne sort du poste : en dev, une adresse absente de cette liste n'est ni envoyée ni enregistrée.
		$this->devSendOnly = \mail\MailSetting::$devSendOnly;
		\mail\MailSetting::$devSendOnly = [];

		// Écriture de masse de fixture, dans la transaction du test : un tableau et non un élément,
		// select()->update($e) bornerait la mise à jour à une seule ligne. end() saute un créneau dont
		// la marque ne change pas en la reposant, c'est ce qui le tient à l'écart.
		Date::model()
			->where('orderEndAt BETWEEN NOW() - INTERVAL 6 HOUR AND NOW()')
			->update(['orderEndEmailedAt' => new \Sql('orderEndAt')]);

	}

	public function tearDown(): void {

		\mail\MailSetting::$devSendOnly = $this->devSendOnly;

		parent::tearDown();

	}

	public function testASharedShopWithoutEmailWritesToTheLegalEmail(): void {

		\user\ConnectionLib::setOnline(\user\UserLib::getById(\user\UserSetting::$apiUserId));

		$eShop = new Shop([
			'name' => 'Boutique '.uniqid(),
			'fqn' => 'test-date-end-'.uniqid(),
			'structure' => $this->eStructure,
			'type' => Shop::PRIVATE,
			'shared' => TRUE,
			'email' => NULL
		]);

		ShopLib::create($eShop);

		$eDate = new Date([
			'shop' => $eShop,
			'type' => Date::PRIVATE,
			'structure' => $this->eStructure,
			'status' => Date::ACTIVE,
			'orderStartAt' => NULL,
			'orderEndAt' => NULL,
			'deliveryDate' => date('Y-m-d', \Clock::shift('+1 day')),
			'points' => [],
			'catalogs' => [],
			'source' => 'date-catalog'
		]);

		DateLib::create($eDate);

		// Décor : end() compare orderEndAt au NOW() de MySQL, que \Clock ne fige pas. build() n'a rien
		// à valider sur une date relative à l'horloge de la base, qu'aucun formulaire ne poste.
		Date::model()->update($eDate, [
			'orderEndAt' => new \Sql('NOW() - INTERVAL 1 HOUR'),
			'orderEndEmailedAt' => NULL
		]);

		DateLib::end();

		$eDateEmailed = Date::model()
			->select(['orderEndAt', 'orderEndEmailedAt'])
			->whereId($eDate)
			->get();

		$this->assertEquals(substr($eDateEmailed['orderEndAt'], 0, 10), $eDateEmailed['orderEndEmailedAt'], 'le créneau d\'une boutique collective sans adresse est traité par end() sans lever');

	}

	public function testTheDateOfAnAmapIsLeftToTheAmap(): void {

		\user\ConnectionLib::setOnline(\user\UserLib::getById(\user\UserSetting::$apiUserId));

		$eShop = new Shop([
			'name' => 'Boutique '.uniqid(),
			'fqn' => 'test-date-end-'.uniqid(),
			'structure' => $this->eStructure,
			'type' => Shop::PRIVATE,
			'shared' => FALSE,
			'email' => NULL,
			'emailEndDate' => TRUE
		]);

		ShopLib::create($eShop);

		$eDate = new Date([
			'shop' => $eShop,
			'type' => Date::PRIVATE,
			'structure' => $this->eStructure,
			'status' => Date::ACTIVE,
			'orderStartAt' => NULL,
			'orderEndAt' => NULL,
			'deliveryDate' => date('Y-m-d', \Clock::shift('+1 day')),
			'points' => [],
			'catalogs' => [],
			'source' => 'date-catalog'
		]);

		DateLib::create($eDate);

		// Décor, pour la raison écrite dans le cas précédent.
		Date::model()->update($eDate, [
			'orderEndAt' => new \Sql('NOW() - INTERVAL 1 HOUR'),
			'orderEndEmailedAt' => NULL
		]);

		// Décor : la structure de l'API passe AMAP dans la transaction du cas, aucun geste du produit ne
		// changeant le type d'une structure.
		$type = $this->eStructure['type'];

		\structure\Structure::model()->update($this->eStructure, ['type' => \structure\Structure::AMAP]);

		// En dev, un e-mail ne s'enregistre que si son adresse est dans `MailSetting::$devSendOnly`, puis il
		// part chez le fournisseur : l'adresse de la boutique y est mise, et les requêtes HTTP sont fermées
		// (`CurlLib::setLocked()`), comme dans `selling/CustomerDocumentEmail`. Le refus que l'envoi
		// signale alors est tu.
		\mail\MailSetting::$devSendOnly = [mb_strtolower($this->eStructure['legalEmail'])];
		\util\CurlLib::setLocked(TRUE);
		set_error_handler(fn(int $code, string $message): bool => TRUE);

		try {

			$emailLast = $this->emailLast();

			DateLib::end();

			$this->assertEquals([NULL, $emailLast], [$this->endEmailedAt($eDate), $this->emailLast()], 'end() marque la date d\'une AMAP, ou lui écrit');

			\structure\Structure::model()->update($this->eStructure, ['type' => $type]);

			DateLib::end();

		} finally {
			restore_error_handler();
			\util\CurlLib::setLocked(FALSE);
		}

		$this->assertTrue($this->endEmailedAt($eDate) !== NULL, 'témoin : end() ne marque pas la même date sous une structure qui n\'est pas une AMAP');
		$this->assertTrue($this->emailLast() > $emailLast, 'témoin : end() n\'écrit pas à la même date sous une structure qui n\'est pas une AMAP');

	}

	private function endEmailedAt(Date $eDate): ?string {

		return Date::model()
			->select('orderEndEmailedAt')
			->whereId($eDate)
			->get()['orderEndEmailedAt'];

	}

	private function emailLast(): int {
		return (int)\mail\Email::model()->select(['id' => new \Sql('MAX(id)', 'int')])->get()['id'];
	}

}
