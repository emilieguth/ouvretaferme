<?php
namespace user;

/**
 * Un écran qui affiche les CGU d'une fonctionnalité (`new \user\TosUi()->getFeature(\user\Tos::X)`) dit à
 * l'utilisateur que le geste qui suit les accepte : ce geste enregistre donc l'acceptation
 * (`TosLib::acceptOnFeature($eUser, \user\Tos::X)`), pour la même fonctionnalité, et aucun geste n'accepte
 * des CGU qu'aucun écran n'a affichées (décidé le 2026-11-15).
 *
 * **De quoi c'est l'inventaire.** Les fichiers PHP suivis par git, hors tests et hors `TosLib`, qui :
 * - posent l'affichage, par un appel à `TosLib::isPendingForFeature()` : chaque appel est un site,
 *   l'action de page qui l'écrit (`proof.p.php:create`, `new LoanPage` pour le constructeur d'une page) ou
 *   la méthode de Lib qui l'écrit (`Proof.l.php:fillLoans`) ;
 * - acceptent, par un appel à `TosLib::acceptOnFeature()` : chaque appel est un site, l'action de page qui
 *   l'écrit ; un appel écrit dans une méthode de Lib (`FileLib::acceptTosByPage()`) vaut pour chaque action
 *   de page qui appelle cette méthode ;
 * - rendent la ligne, par `->getFeature(\user\Tos::X)` ou sa phrase seule, `->getFeatureText(\user\Tos::X)`, dans un
 *   fichier qui nomme `TosUi`.
 *
 * La déclaration `DISPLAYS` relie chaque site qui pose l'affichage à la fonctionnalité qu'il annonce, à
 * l'écran qui rend la ligne et aux actions qui l'acceptent. Le code fait foi : un site apparu se déclare,
 * un site disparu se retire de la déclaration, et une acceptation déclarée qui disparaît laisse un écran
 * qui annonce ce que son geste n'enregistre plus, ce qui se répare dans le code.
 *
 * Ce qu'elle ne voit pas : les conditions de part et d'autre (dossier fixe, offre de lecture, origine du
 * dépôt), que seul un test de comportement prend (`base/user/test/Tos.t.php`), et le lien réel entre un
 * écran et l'action que son formulaire appelle, qui passe par une URL et du JS : la déclaration l'affirme.
 * Le report d'une acceptation écrite dans un Lib ne descend que d'un niveau : une page qui l'atteint par
 * un second Lib la perd, et l'appel se remonte alors d'un cran, jusqu'au Lib que la page appelle. Un écran
 * se reconnaît à son fichier : un second rendu de la même fonctionnalité dans un `.u.php` déjà déclaré
 * passe sans déclaration.
 *
 * Lancement : dev/test package=user file=TosFeatureSentinel
 */
class TosFeatureSentinelTest extends \dev\SentinelTest {

	/** Le Lib qui définit les deux méthodes, et s'appelle lui-même. */
	const DEFINITION = 'base/user/lib/Tos.l.php';

	/**
	 * Chaque site qui pose l'affichage des CGU d'une fonctionnalité, la fonctionnalité que la ligne nomme,
	 * l'écran qui la rend (`screen`) et les actions qui enregistrent l'acceptation au geste qu'elle annonce.
	 */
	const DISPLAYS = [
		'accounting/bank/page/account.p.php:create' => [
			'feature' => Tos::BANK_STATEMENT,
			'screen' => 'accounting/bank/ui/BankAccount.u.php',
			'accept' => ['accounting/bank/page/account.p.php:doCreate'],
			'reason' => "le relevé facultatif de la création d'un compte, accepté à la création avec un PDF, seul lu",
		],
		'accounting/bank/page/import.p.php:/banque/imports:import' => [
			'feature' => Tos::BANK_STATEMENT,
			'screen' => 'accounting/bank/ui/Cashflow.u.php',
			'accept' => ['accounting/bank/page/import.p.php:/banque/imports:doImport'],
			'reason' => "le panneau d'import d'un relevé, accepté à l'import d'un PDF, seul lu",
		],
		'accounting/company/lib/ProofAddress.l.php:fillTosFeature' => [
			'feature' => Tos::PROOF_EMAIL,
			'screen' => 'accounting/company/ui/ProofAddress.u.php',
			'accept' => ['accounting/company/page/proofAddress.p.php:doAccept'],
			'reason' => "la copie de l'adresse de dépôt par e-mail, acceptée au « J'accepte » du panneau qui la copie",
		],
		'accounting/company/page/accountingHelp.p.php:/@/company/accountingHelp' => [
			'feature' => Tos::ACCOUNTING_HELP,
			'screen' => 'accounting/company/ui/AccountingHelp.u.php',
			'accept' => ['accounting/company/page/accountingHelp.p.php:doCreate'],
			'reason' => "l'étape des documents de la demande d'aide, acceptée à l'envoi de la demande",
		],
		// L'action accepte aussi au redépôt d'un document illisible (`replace`), où la zone n'affiche pas la
		// ligne : n'accepte que si une version des CGU est parue depuis le premier dépôt, qui avait accepté.
		// Écart laissé tel quel (décidé le 2026-11-15).
		'accounting/loan/page/index.p.php:new LoanPage' => [
			'feature' => Tos::LOAN,
			'screen' => 'accounting/loan/ui/Reading.u.php',
			'accept' => ['accounting/loan/page/reading.p.php:doCreate'],
			'reason' => "la zone du document de la banque à la création d'un emprunt, acceptée au dépôt du document",
		],
		'accounting/loan/page/realignment.p.php:new RealignmentPage' => [
			'feature' => Tos::LOAN,
			'screen' => 'accounting/loan/ui/Reading.u.php',
			'accept' => ['accounting/loan/page/reading.p.php:doCreate'],
			'reason' => "la zone du document de la banque au recalage d'un emprunt, acceptée au dépôt du document",
		],
		'accounting/proof/lib/Proof.l.php:fillLoans' => [
			'feature' => Tos::LOAN,
			'screen' => 'accounting/proof/ui/Proof.u.php',
			'accept' => ['accounting/loan/page/reading.p.php:doCreateFromProof'],
			'reason' => "« Créer l'emprunt depuis ce document » dans le dossier Emprunts, que la création envoie à la lecture",
		],
		'accounting/proof/lib/Proof.l.php:fillSales' => [
			'feature' => Tos::SALES_IMPORT,
			'screen' => 'accounting/proof/ui/Proof.u.php',
			'accept' => ['commercialisation/external/page/document.p.php:doCreateFromProof'],
			'reason' => "« Créer la vente » sur la fiche d'un justificatif lu comme une vente, que la création envoie à la lecture de l'import",
		],
		'accounting/proof/page/index.p.php:/@/justificatifs' => [
			'feature' => Tos::PROOF,
			'screen' => 'accounting/proof/ui/Proof.u.php',
			'accept' => ['accounting/proof/page/proof.p.php:doCreate', 'accounting/proof/page/proof.p.php:doCreateFile', 'accounting/proof/page/proof.p.php:doRead'],
			'reason' => "la zone de dépôt en ligne des justificatifs, acceptée au dépôt d'un fichier ou d'une page, et à « Terminer », qui relance la lecture",
		],
		'accounting/proof/page/proof.p.php:create' => [
			'feature' => Tos::PROOF,
			'screen' => 'accounting/proof/ui/Proof.u.php',
			'accept' => ['accounting/proof/page/proof.p.php:doCreate', 'accounting/proof/page/proof.p.php:doCreateFile', 'accounting/proof/page/proof.p.php:doRead'],
			'reason' => "le panneau de dépôt des justificatifs, accepté au dépôt d'un fichier ou d'une page, et à « Terminer », qui relance la lecture",
		],
		'accounting/proof/page/mine.p.php:create' => [
			'feature' => Tos::PROOF,
			'screen' => 'accounting/proof/ui/Proof.u.php',
			'accept' => ['accounting/proof/page/mine.p.php:doCreate', 'accounting/proof/page/mine.p.php:doCreateFile', 'accounting/proof/page/mine.p.php:doRead'],
			'reason' => "le panneau de dépôt de « Mes justificatifs », accepté au dépôt d'un fichier ou d'une page, et à « Terminer », qui relance la lecture",
		],
		'base/structure/page/apiKey.p.php:create' => [
			'feature' => Tos::PROOF_API,
			'screen' => 'base/structure/ui/ApiKey.u.php',
			'accept' => ['base/structure/page/apiKey.p.php:doCreate'],
			'reason' => "la phrase au-dessus du bouton qui crée une clé déposant des justificatifs, acceptée à la création de la clé",
		],
		'base/structure/lib/ApiKey.l.php:fillManage' => [
			'feature' => Tos::PROOF_API,
			'screen' => 'base/structure/ui/ApiKey.u.php',
			'accept' => ['base/structure/page/apiKey.p.php:doAcceptTos'],
			'reason' => "« J'accepte » au-dessus des clés et des applications du connecté, quand l'une d'elles dépose déjà des justificatifs",
		],
		'commercialisation/external/page/document.p.php:create' => [
			'feature' => Tos::SALES_IMPORT,
			'screen' => 'commercialisation/external/ui/Document.u.php',
			'accept' => ['commercialisation/external/page/document.p.php:doCreate'],
			'reason' => "le panneau de dépôt d'un document de vente, accepté au dépôt",
		],
	];

	/** @var array<string, array> Les jetons des fichiers lus, par chemin depuis la racine. */
	private array $tokens = [];

	private array $inventory = [];

	public function init() {

		foreach($this->getPhpTokens(['isPendingForFeature', 'acceptOnFeature', 'TosUi']) as $file => $tokens) {

			if(self::isRead($file)) {
				$this->tokens[$file] = $tokens;
			}

		}

		// Les pages qui appellent une méthode de Lib qui accepte, que le premier passage ne lit pas.
		$methods = array_map(fn(string $method) => substr($method, strrpos($method, ':') + 1), array_keys(self::findLibAcceptances($this->tokens)));

		if($methods !== []) {

			foreach($this->getPhpTokens($methods, '.p.php') as $file => $tokens) {

				if(self::isRead($file)) {
					$this->tokens[$file] ??= $tokens;
				}

			}

		}

		$this->inventory = self::inventory($this->tokens);

	}

	private static function isRead(string $file): bool {
		return (str_contains($file, '/test/') === FALSE and $file !== self::DEFINITION);
	}

	public function testEveryDisplayIsDeclared(): void {

		$found = array_keys($this->inventory['displays']);
		$declared = array_keys(self::DISPLAYS);

		$new = array_values(array_diff($found, $declared));
		$stale = array_values(array_diff($declared, $found));

		$this->assertEquals([], $new, "site qui pose l'affichage des CGU d'une fonctionnalité sans être déclaré dans TosFeatureSentinelTest::DISPLAYS (base/user/test/TosFeatureSentinel.t.php), à y déclarer avec la fonctionnalité que l'écran affiche et l'action qui enregistre l'acceptation (TosLib::acceptOnFeature()) : ".implode(' · ', array_map(fn(string $site) => $site.' (ligne '.$this->inventory['displays'][$site].')', $new)));
		$this->assertEquals([], $stale, "site déclaré dans TosFeatureSentinelTest::DISPLAYS qui ne pose plus l'affichage des CGU, à retirer de la déclaration : ".implode(' · ', $stale));

	}

	public function testEveryAcceptanceFollowsADisplay(): void {

		$declared = $this->getDeclaredAcceptances();
		$found = $this->inventory['accepts'];

		$new = [];

		foreach($found as $site => $accept) {

			if(array_key_exists($site, $declared) === FALSE) {
				$new[] = $site.' (ligne '.$accept['line'].' de '.$accept['file'].')';
			}

		}

		$lost = [];

		foreach($declared as $site => $displays) {

			if(array_key_exists($site, $found) === FALSE) {
				$lost[] = $site.', déclarée pour '.implode(', ', $displays);
			}

		}

		$mismatch = [];

		foreach(self::DISPLAYS as $display => $declaration) {

			foreach($declaration['accept'] as $site) {

				if(array_key_exists($site, $found) === FALSE) {
					continue;
				}

				foreach(array_unique($found[$site]['features']) as $feature) {

					if($feature !== $declaration['feature']) {
						$mismatch[] = $site.' accepte '.$feature.' alors que '.$display.' affiche '.$declaration['feature'];
					}

				}

			}

		}

		$this->assertEquals([], $new, "action qui enregistre l'acceptation des CGU d'une fonctionnalité sans qu'aucun écran déclaré les affiche : afficher la ligne (new \\user\\TosUi()->getFeature()) sur l'écran du geste et déclarer son site dans TosFeatureSentinelTest::DISPLAYS, ou retirer l'acceptation : ".implode(' · ', $new));
		$this->assertEquals([], $lost, "écran qui affiche les CGU d'une fonctionnalité dont l'action n'enregistre plus l'acceptation : remettre TosLib::acceptOnFeature() dans l'action (le code se répare, pas la déclaration), ou, si l'écran a changé d'action, corriger son entrée de TosFeatureSentinelTest::DISPLAYS : ".implode(' · ', $lost));
		$this->assertEquals([], $mismatch, "action qui accepte les CGU d'une autre fonctionnalité que celle que son écran affiche, à aligner dans le code : ".implode(' · ', $mismatch));

	}

	public function testEveryFeatureIsDisplayedAndAccepted(): void {

		$features = Tos::model()->getPropertyEnum('feature');

		$declaredFeatures = array_unique(array_column(self::DISPLAYS, 'feature'));
		$screens = array_unique(array_values($this->inventory['screens']));
		$accepted = array_unique(array_merge(...array_values(array_column($this->inventory['accepts'], 'features'))));

		$this->assertEquals([], array_values(array_diff($declaredFeatures, $features)), "fonctionnalité déclarée dans TosFeatureSentinelTest::DISPLAYS qui n'est pas une valeur de Tos::feature : ".implode(', ', array_diff($declaredFeatures, $features)));
		$this->assertEquals([], array_values(array_diff($features, $screens)), "valeur de Tos::feature qu'aucun écran n'affiche par new \\user\\TosUi()->getFeature(), à afficher sur l'écran du geste ou à retirer de l'enum : ".implode(', ', array_diff($features, $screens)));
		$this->assertEquals([], array_values(array_diff($features, $accepted)), "valeur de Tos::feature qu'aucune action n'accepte par TosLib::acceptOnFeature(), à enregistrer dans l'action du geste que l'écran annonce, ou à retirer de l'enum : ".implode(', ', array_diff($features, $accepted)));

	}

	public function testEveryScreenIsDeclared(): void {

		$found = array_keys($this->inventory['screens']);
		$declared = array_values(array_unique(array_map(fn(array $declaration) => $declaration['screen'].':'.$declaration['feature'], self::DISPLAYS)));

		$this->assertEquals([], array_values(array_diff($found, $declared)), "écran qui rend la ligne des CGU d'une fonctionnalité (new \\user\\TosUi()->getFeature()) sans qu'aucune entrée de TosFeatureSentinelTest::DISPLAYS ne le nomme : déclarer le site de la page qui pose son affichage, avec cet écran en screen et l'action qui accepte : ".implode(' · ', array_diff($found, $declared)));
		$this->assertEquals([], array_values(array_diff($declared, $found)), "écran déclaré en screen dans TosFeatureSentinelTest::DISPLAYS qui ne rend plus la ligne de cette fonctionnalité, à corriger dans la déclaration : ".implode(' · ', array_diff($declared, $found)));

	}

	public function testDeclarationIsComplete(): void {

		$found = [];

		foreach(self::DISPLAYS as $display => $declaration) {

			if($declaration['reason'] === '' or $declaration['accept'] === [] or $declaration['feature'] === '' or $declaration['screen'] === '') {
				$found[] = $display;
			}

		}

		$this->assertEquals([], $found, "entrée de TosFeatureSentinelTest::DISPLAYS sans raison, sans fonctionnalité, sans écran ou sans action qui accepte : ".implode(' · ', $found));

	}

	public function testEveryCallNamesItsFeature(): void {

		$this->assertEquals([], $this->inventory['unreadable'], "appel à acceptOnFeature() ou à getFeature() dont la fonctionnalité ne se lit pas : la passer par sa constante \\user\\Tos::X, que la sentinelle relie à l'écran : ".implode(' · ', $this->inventory['unreadable']));

	}

	/**
	 * Le témoin sur le dépôt : chaque acceptation trouvée, retirée en mémoire seule, disparaît de
	 * l'inventaire et fait nommer l'écran qui la perd. Prouve que retirer l'appel d'une action, celle de
	 * « Mes justificatifs » comprise, ne passe pas.
	 */
	public function testRemovingAnAcceptanceIsCaught(): void {

		$this->assertTrue($this->inventory['accepts'] !== [], 'le témoin ne trouve plus aucune acceptation dans le dépôt');

		foreach($this->inventory['accepts'] as $site => $accept) {

			$tokens = $this->tokens;

			foreach($accept['positions'] as $position) {
				$tokens[$accept['file']][$position][1] = 'removed';
			}

			$this->assertFalse(array_key_exists($site, self::inventory($tokens)['accepts']), 'retirer les appels de '.$accept['file'].' depuis la ligne '.$accept['line'].' laisse '.$site.' dans l\'inventaire');

		}

	}

	public function testDetectors(): void {

		$page = <<<'CODE'
		<?php
		new \proof\ProofPage($load)
			->create(function($data) {
				$data->tosFeature = \user\TosLib::isPendingForFeature(\user\ConnectionLib::getOnline());
			})
			->post('doCreate', function($data) {
				if($data->read) {
					\user\TosLib::acceptOnFeature(\user\ConnectionLib::getOnline(), \user\Tos::PROOF);
				} else {
					\user\TosLib::acceptOnFeature(\user\ConnectionLib::getOnline(), \user\Tos::LOAN);
				}
			})
			->post('doCreateFile', fn($data) => \proof\FileLib::acceptByPage($data->e));
		new \loan\LoanPage(function($data) {
			$data->tosFeature = \user\TosLib::isPendingForFeature(\user\ConnectionLib::getOnline());
		})
			->doCreate(function($data) {
				\user\TosLib::acceptOnFeature(\user\ConnectionLib::getOnline(), $data->feature);
			});
		CODE;

		$lib = <<<'CODE'
		<?php
		namespace proof;
		class FileLib {
			public static function acceptByPage(File $e): void {
				\user\TosLib::acceptOnFeature(\user\ConnectionLib::getOnline(), \user\Tos::LOAN);
			}
			public static function fill(): void {
				$tos = \user\TosLib::isPendingForFeature(\user\ConnectionLib::getOnline());
			}
		}
		CODE;

		$ui = <<<'CODE'
		<?php
		namespace proof;
		class ProofUi {
			public function getDeposit(): string {
				return new \user\TosUi()->getFeature(\user\Tos::SALES_IMPORT).$this->getFeature('autre');
			}
			public function getSub(): string {
				return new \user\TosUi()->getFeatureText(\user\Tos::LOAN);
			}
		}
		CODE;

		$inventory = self::inventory([
			'a/page/x.p.php' => \dev\SentinelLib::getTokens($page),
			'a/lib/File.l.php' => \dev\SentinelLib::getTokens($lib),
			'a/ui/Proof.u.php' => \dev\SentinelLib::getTokens($ui),
		]);

		$this->assertEquals(['a/page/x.p.php:create', 'a/page/x.p.php:new LoanPage', 'a/lib/File.l.php:fill'], array_keys($inventory['displays']), 'les sites qui posent l\'affichage, nommés par leur action ou leur méthode');
		$this->assertEquals(['a/page/x.p.php:doCreate' => [Tos::PROOF, Tos::LOAN], 'a/page/x.p.php:doCreateFile' => [Tos::LOAN]], array_map(fn(array $accept) => $accept['features'], $inventory['accepts']), 'les acceptations, celle de la méthode de Lib reportée sur l\'action qui l\'appelle');
		$this->assertEquals(2, count($inventory['accepts']['a/page/x.p.php:doCreate']['positions']), 'une action qui accepte à deux endroits garde les deux, que le témoin retire ensemble, chacun avec sa fonctionnalité');
		$this->assertEquals(['a/ui/Proof.u.php:'.Tos::SALES_IMPORT => Tos::SALES_IMPORT, 'a/ui/Proof.u.php:'.Tos::LOAN => Tos::LOAN], $inventory['screens'], 'l\'écran, par sa constante, la ligne comme sa phrase seule, pas un autre getFeature()');
		$this->assertEquals(['a/page/x.p.php:18 (acceptOnFeature)', 'a/ui/Proof.u.php:5 (getFeature)'], $inventory['unreadable'], 'les appels sans constante Tos::X');

		$inventory = self::inventory([
			'a/lib/File.l.php' => \dev\SentinelLib::getTokens($lib),
		]);

		$this->assertEquals(['a/lib/File.l.php:acceptByPage'], array_keys($inventory['accepts']), 'une méthode de Lib qui accepte sans être appelée par une page reste un site');

	}

	/**
	 * Chaque action déclarée comme acceptant, avec les sites d'affichage qui la déclarent.
	 *
	 * @return array<string, string[]>
	 */
	private function getDeclaredAcceptances(): array {

		$declared = [];

		foreach(self::DISPLAYS as $display => $declaration) {

			foreach($declaration['accept'] as $site) {
				$declared[$site][] = $display;
			}

		}

		return $declared;

	}

	/**
	 * L'inventaire de `$tokens`, jetons par chemin :
	 * - `displays` : site => ligne, pour chaque appel à `isPendingForFeature()` ;
	 * - `accepts` : site => fonctionnalités, fichier, première ligne et positions des jetons qui acceptent, pour chaque
	 *   appel à `acceptOnFeature()` ou à une méthode de Lib qui l'appelle ;
	 * - `screens` : `<fichier>:<fonctionnalité>` => fonctionnalité, pour chaque `->getFeature(Tos::X)` ou
	 *   `->getFeatureText(Tos::X)` d'un écran, hors de `Tos.u.php` qui bâtit l'une sur l'autre ;
	 * - `unreadable` : les appels dont la fonctionnalité n'est pas une constante `Tos::X`.
	 */
	private static function inventory(array $tokens): array {

		$inventory = ['displays' => [], 'accepts' => [], 'screens' => [], 'unreadable' => []];

		$libAcceptances = self::findLibAcceptances($tokens);
		$called = [];

		foreach($tokens as $file => $fileTokens) {

			$functions = self::getFunctions($fileTokens);
			$isPage = str_ends_with($file, '.p.php');
			// `TosUi` bâtit la ligne sur sa phrase seule : ce n'est pas un écran
			$isUi = (
				$file !== 'base/user/ui/Tos.u.php' and
				array_any($fileTokens, fn(array $token) => str_contains($token[1], 'TosUi'))
			);
			$namespace = \dev\SentinelLib::getNamespace($fileTokens);

			foreach($fileTokens as $position => [$type, $text, $line]) {

				if($type !== T_STRING or ($fileTokens[$position + 1][0] ?? NULL) !== '(') {
					continue;
				}

				$previous = $fileTokens[$position - 1][0] ?? NULL;

				if($text === 'isPendingForFeature' and $previous === T_DOUBLE_COLON) {

					$inventory['displays'][$file.':'.self::getSite($fileTokens, $position, $isPage, $functions)] ??= $line;

				} else if($text === 'acceptOnFeature' and $previous === T_DOUBLE_COLON) {

					$feature = self::getFeatureArgument($fileTokens, $position + 1);

					if($feature === NULL) {
						$inventory['unreadable'][] = $file.':'.$line.' (acceptOnFeature)';
					} else if($isPage) {
						self::addAcceptance($inventory['accepts'], $file.':'.self::getSite($fileTokens, $position, TRUE, $functions), $feature, $file, $line, $position);
					}

				} else if(in_array($text, ['getFeature', 'getFeatureText'], TRUE) and $isUi and in_array($previous, [T_OBJECT_OPERATOR, T_NULLSAFE_OBJECT_OPERATOR], TRUE)) {

					$feature = self::getFeatureArgument($fileTokens, $position + 1);

					if($feature === NULL) {
						$inventory['unreadable'][] = $file.':'.$line.' ('.$text.')';
					} else {
						$inventory['screens'][$file.':'.$feature] = $feature;
					}

				} else if($isPage and $previous === T_DOUBLE_COLON) {

					$class = self::getClassName($fileTokens[$position - 2] ?? [NULL, ''], $namespace);
					$method = $class.'::'.$text;

					foreach($libAcceptances as $libMethod => $accept) {

						if(strcasecmp(substr($libMethod, strpos($libMethod, ':') + 1), $method) === 0) {
							$called[$libMethod] = TRUE;
							foreach($accept['features'] as $feature) {
								self::addAcceptance($inventory['accepts'], $file.':'.self::getSite($fileTokens, $position, TRUE, $functions), $feature, $file, $line, $position);
							}
						}

					}

				}

			}

		}

		// Une méthode de Lib qui accepte sans qu'aucune page l'appelle reste un site, à déclarer ou à retirer.
		foreach(array_diff_key($libAcceptances, $called) as $libMethod => $accept) {
			$inventory['accepts'][$accept['file'].':'.substr($libMethod, strrpos($libMethod, ':') + 1)] = $accept;
		}

		return $inventory;

	}

	/**
	 * Un site qui accepte à plusieurs endroits garde chacun, avec sa fonctionnalité : le témoin les retire
	 * tous, et chacune se confronte à celle que l'écran déclare.
	 */
	private static function addAcceptance(array &$accepts, string $site, string $feature, string $file, int $line, int $position): void {

		$accepts[$site] ??= ['features' => [], 'file' => $file, 'line' => $line, 'positions' => []];
		$accepts[$site]['features'][] = $feature;
		$accepts[$site]['positions'][] = $position;

	}

	/**
	 * Les méthodes de Lib qui appellent `acceptOnFeature()`, par `<fichier>:<classe>::<méthode>`.
	 *
	 * @return array<string, array{features: string[], file: string, line: int, positions: int[]}>
	 */
	private static function findLibAcceptances(array $tokens): array {

		$found = [];

		foreach($tokens as $file => $fileTokens) {

			if(str_ends_with($file, '.p.php')) {
				continue;
			}

			$functions = NULL;

			foreach($fileTokens as $position => [$type, $text, $line]) {

				if(
					$type !== T_STRING or $text !== 'acceptOnFeature' or
					($fileTokens[$position - 1][0] ?? NULL) !== T_DOUBLE_COLON or
					($fileTokens[$position + 1][0] ?? NULL) !== '('
				) {
					continue;
				}

				$feature = self::getFeatureArgument($fileTokens, $position + 1);

				if($feature === NULL) {
					continue;
				}

				$functions ??= self::getFunctions($fileTokens);
				$method = self::getSite($fileTokens, $position, FALSE, $functions);
				$class = self::getDeclaredClass($fileTokens, $position);

				self::addAcceptance($found, $file.':'.$class.'::'.$method, $feature, $file, $line, $position);

			}

		}

		return $found;

	}

	/**
	 * Le site du jeton à `$position` : dans une page, l'action dont la closure le contient, nommée par le
	 * premier argument de l'appel quand c'est une chaîne (`->post('doCreate', …)`), sinon par la méthode
	 * (`->create(…)`), ou `new <Page>` pour le constructeur ; ailleurs, la méthode qui le contient.
	 */
	private static function getSite(array $tokens, int $position, bool $isPage, array $functions): string {

		if($isPage === FALSE) {

			foreach($functions as [$open, $close]) {

				if($open < $position and $position < $close) {
					return self::getFunctionName($tokens, $open);
				}

			}

			return '?';

		}

		$outer = NULL;
		$depth = 0;

		for($i = 0; $i < $position; $i++) {

			$type = $tokens[$i][0];

			if(in_array($type, ['(', '[', '{', T_CURLY_OPEN, T_DOLLAR_OPEN_CURLY_BRACES], TRUE)) {

				if($depth === 0) {
					$outer = $i;
				}

				$depth++;

			} else if(in_array($type, [')', ']', '}'], TRUE)) {
				$depth--;
			}

		}

		if($outer === NULL or $depth === 0) {
			return '?';
		}

		if($tokens[$outer][0] === '(') {

			$name = $tokens[$outer - 1] ?? [NULL, ''];

			if($name[0] === T_STRING and ($tokens[$outer - 2][0] ?? NULL) === T_OBJECT_OPERATOR) {

				$first = $tokens[$outer + 1] ?? [NULL, ''];

				return ($first[0] === T_CONSTANT_ENCAPSED_STRING and ($tokens[$outer + 2][0] ?? NULL) === ',') ? substr($first[1], 1, -1) : $name[1];

			}

			if(($tokens[$outer - 2][0] ?? NULL) === T_NEW) {
				return 'new '.substr($name[1], strrpos('\\'.$name[1], '\\'));
			}

			return '?';

		}

		$name = self::getFunctionName($tokens, $outer);

		if($name !== '{closure}') {
			return $name;
		}

		// Une closure rangée dans une variable de la page : `$createElement = function($data) { … }`.
		for($i = $outer; $i > 0; $i--) {

			if($tokens[$i][0] === T_FUNCTION) {
				return (($tokens[$i - 1][0] ?? NULL) === '=' and ($tokens[$i - 2][0] ?? NULL) === T_VARIABLE) ? $tokens[$i - 2][1] : '?';
			}

		}

		return '?';

	}

	/**
	 * La fonctionnalité nommée dans les arguments de l'appel ouvert à `$open`, par sa constante
	 * (`\user\Tos::BANK_STATEMENT`), rendue sous sa valeur en base (`bank-statement`, `Tos.m.php`), ou
	 * NULL quand aucune constante de `Tos` ne s'y lit.
	 */
	private static function getFeatureArgument(array $tokens, int $open): ?string {

		$close = \dev\SentinelLib::getClosing($tokens, $open);

		for($i = $open + 1; $i < $close; $i++) {

			if(
				$tokens[$i][0] === T_DOUBLE_COLON and
				($tokens[$i + 1][0] ?? NULL) === T_STRING and
				preg_match('/(^|\\\\)Tos$/', $tokens[$i - 1][1]) === 1
			) {
				return strtolower(str_replace('_', '-', $tokens[$i + 1][1]));
			}

		}

		return NULL;

	}

	/** La classe nommée par le jeton qui précède `::`, avec son espace de noms. */
	private static function getClassName(array $token, string $namespace): string {

		return match($token[0]) {
			T_NAME_FULLY_QUALIFIED => ltrim($token[1], '\\'),
			T_NAME_QUALIFIED, T_STRING => ($namespace === '') ? $token[1] : $namespace.'\\'.$token[1],
			default => '',
		};

	}

	/** La classe déclarée dans le fichier avant `$position`, avec son espace de noms. */
	private static function getDeclaredClass(array $tokens, int $position): string {

		$class = '';

		for($i = 0; $i < $position; $i++) {

			if($tokens[$i][0] === T_CLASS and ($tokens[$i + 1][0] ?? NULL) === T_STRING) {
				$class = $tokens[$i + 1][1];
			}

		}

		$namespace = \dev\SentinelLib::getNamespace($tokens);

		return ($namespace === '') ? $class : $namespace.'\\'.$class;

	}

}
?>
