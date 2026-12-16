<?php
namespace mail;

/**
 * La page publique `/optIn/{structure}/{checksum}` poste sur `mail/contact:doUpdateOptInByEmail`
 * l'adresse que la personne tape. Accepter les communications crée le contact s'il manque : l'adresse
 * passe donc par `build()`, comme l'inscription à l'infolettre. Sans cela, n'importe quelle chaîne,
 * vide comprise, entrait en contact de la structure.
 *
 * Tout se joue en transaction annulée par tearDown(), la base de dev étant partagée.
 *
 * Lancement : dev/test package=mail file=OptInByEmail
 */
class OptInByEmailTest extends \dev\TransactionTest {

	const STRUCTURE = \structure\FixtureLib::F1;

	protected \structure\Structure $eStructure;

	public function init(): void {

		$this->eStructure = \structure\StructureLib::getById(self::STRUCTURE);

	}

	protected function getTransactionModel(): \ModuleModel {
		return Contact::model();
	}

	public function testInvalidAddressRefused(): void {

		foreach(['pas une adresse', 'jean@exemple', ''] as $email) {

			$this->assertEquals(\FailAction::class, $this->post($email), 'l\'adresse « '.$email.' » est refusée');

			$this->assertEquals(0, Contact::model()
				->whereStructure($this->eStructure)
				->whereEmail($email)
				->count(), 'aucun contact n\'est créé pour l\'adresse « '.$email.' »');

		}

	}

	public function testValidAddressRegistered(): void {

		$email = 'optin-'.uniqid().'@example.org';

		$this->assertEquals(\ViewAction::class, $this->post(strtoupper($email)), 'une adresse valide est acceptée');

		$eContact = Contact::model()
			->select(['email', 'optIn', 'newsletter'])
			->whereStructure($this->eStructure)
			->whereEmail($email)
			->get();

		$this->assertTrue($eContact->notEmpty(), 'le contact est créé, l\'adresse ramenée en minuscules');
		$this->assertEquals($email, $eContact['email'], 'l\'adresse enregistrée est en minuscules');
		$this->assertTrue($eContact['optIn'], 'le contact accepte les communications');

	}

	/**
	 * Le formulaire de la page publique, posté par une personne sans compte, rendu en classe de l'action levée.
	 */
	private function post(string $email): string {

		$requestMethod = new \ReflectionProperty(\Route::class, 'requestMethod');
		$requestMethodInitial = $requestMethod->getValue();
		$requestMethod->setValue(NULL, 'POST');

		$post = [
			'id' => $this->eStructure['id'],
			'checksum' => $this->eStructure->getChecksum(),
			'email' => $email,
			'consent' => '1'
		];

		[$getInitial, $postInitial, $requestInitial] = [$_GET, $_POST, $_REQUEST];
		[$_GET, $_POST, $_REQUEST] = [[], $post, $post];

		try {

			return \structure\StructureLib::keepConnection(function() {
				\Page::execute([['mail/contact', 'doUpdateOptInByEmail', [], NULL]], new \stdClass());
				return 'aucune action';
			});

		} catch(\Action $action) {
			return get_class($action);
		} finally {
			$requestMethod->setValue(NULL, $requestMethodInitial);
			[$_GET, $_POST, $_REQUEST] = [$getInitial, $postInitial, $requestInitial];
		}

	}

}
?>
