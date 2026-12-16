<?php
namespace account;

/**
 * Test-sentinelle : tout ce que le chantier de l'activité annexe ajoute au produit passe par la porte
 * `Account::isAncillaryOpen()`.
 *
 * La porte (`AccountSetting::IS_ANCILLARY_ACTIVE` et `ANCILLARY_STRUCTURE_BETA`) reste fermée en production
 * jusqu'à la fin du chantier, tous bouts compris (décidé le 05/10/2026), sauf aux structures de la bêta (depuis le
 * 06/11/2026). Elle n'a de valeur que si
 * chaque bout la consulte : rien dans le code ne le rappelle à celui qui écrira une édition ou un seuil dans
 * trois semaines, dans un autre package, et la catégorie de revenu se lit très bien sans elle.
 *
 * La règle : un fichier PHP hors tests qui cite un des symboles du chantier (la catégorie de revenu, la case
 * de la structure, la date de la lettre aux impôts, le déplacement) cite aussi la porte, ou est déclaré dans
 * `EXEMPT` avec sa raison. Les deux sens sont tenus : un fichier apparu sans porte échoue en se nommant, une
 * exemption dont le fichier ne cite plus rien, ou qui consulte désormais la porte, échoue aussi.
 *
 * `isAncillaryWritable()` compte comme la porte : elle la consulte d'abord, puis ajoute la case de la
 * structure. Une lecture qui n'a de sens que pour une structure qui a déclaré son activité annexe l'appelle
 * plutôt que la porte seule.
 *
 * Nommée sans le suffixe `Ai` que demande `framework/dev/test/CLAUDE.md` : les fichiers neufs du chantier n'en
 * portent pas, et la règle « suffixe Ai en conflit » tranche pour son retrait. Le motif `*Sentinel*` de la
 * passe commune la trouve quand même.
 *
 * Lancement : dev/test package=account file=AncillaryGateSentinel
 */
class AncillaryGateSentinelTest extends \dev\SentinelTest {

	/**
	 * Les symboles que seul le chantier emploie. Comparés sans casse et par inclusion, pour attraper
	 * `whereIncomeCategory()` comme `'incomeCategory'`, et `AncillaryMoveLib` comme `AncillaryMove`.
	 */
	const SYMBOLS = ['incomeCategory', 'hasAncillaryActivity', 'ancillaryTaxOfficeInformedAt', 'AncillaryMove'];

	const GATES = ['isAncillaryOpen', 'isAncillaryWritable'];

	/**
	 * Les fichiers qui citent un symbole sans consulter la porte, avec la raison pour laquelle ils n'ont pas à
	 * le faire : ils posent ce que la porte protège, ou ne l'atteignent que derrière elle.
	 */
	const EXEMPT = [
		'accounting/account/module/Account.m.php' => 'module généré, déclare les colonnes incomeCategory et sharedIncomeCategory',
		'accounting/account/module/AncillaryMove.m.php' => 'module généré, déclare la table du déplacement',
		'accounting/account/module/Configuration.m.php' => 'module généré, déclare les colonnes hasAncillaryActivity et ancillaryTaxOfficeInformedAt',
		'accounting/account/lib/Data.o.php' => 'déclare la règle d\'anonymisation de la table du déplacement, qu\'une copie des sauvegardes garde telle quelle : ne lit ni n\'écrit aucun déplacement',
		'accounting/account/lib/Portability.o.php' => 'déclare ce que portent les colonnes json de la table du déplacement pour une copie : ne lit ni n\'écrit aucun déplacement',
		'accounting/account/ui/Alert.u.php' => 'porte les messages des refus de Account::incomeCategory et Account::sharedIncomeCategory et des succès du déplacement, qui ne se lèvent que derrière acceptUpdateIncomeCategory(), acceptUpdateSharedIncomeCategory(), acceptMoveAncillary() et acceptCancel()',
		'accounting/account/page/ancillary.p.php' => 'chaque route se valide par acceptMoveAncillary() ou acceptCancel(), qui consultent isAncillaryWritable() : nommées en chaîne dans validate, elles ne sont pas des jetons que le balayage reconnaît',
		'accounting/account/ui/Ancillary.u.php' => 'affiche ce que account/ancillary et la page du plan de comptes lui préparent derrière la porte : sans elle, la collection des déplacements reste vide et aucune route ne répond',
		'accounting/account/view/index.v.php' => 'passe à AncillaryUi::getMoves() la collection que index.p.php ne remplit que derrière isAncillaryWritable()',
		'accounting/company/ui/Company.u.php' => 'affiche la déclaration de l\'activité annexe à partir de l\'élément Configuration que company/configuration ne charge que derrière isAncillaryOpen()',
		'accounting/journal/module/Operation.e.php' => 'getAncillaryMoveRefusal() et acceptMoveAccount() ne sont appelées que par AncillaryMoveLib, derrière la porte',
		'accounting/account/lib/Configuration.l.php' => 'update() efface la date de la lettre quand hasAncillaryActivity est posté, ce que seule la route doUpdateAncillaryActivity fait, gardée par acceptUpdateAncillaryActivity() ; informTaxOffice() n\'est appelée que par doInformTaxOffice, gardée par acceptInformTaxOffice(), et resetTaxOffice() que par doResetTaxOffice, gardée par acceptResetTaxOffice()',
		'accounting/account/ui/Configuration.u.php' => 'décrit le champ hasAncillaryActivity et updateAncillaryActivity() l\'affiche, ce que seule la page updateAncillaryActivity prépare, derrière isAncillaryOpen()',
		'accounting/journal/ui/IncomeBook.u.php' => 'nomme les catégories des sections des années que IncomeBookLib::getYears() rend derrière l\'une de ses deux portes, isAncillaryWritable() ou FinancialYear::acceptMicroEntreprise() : la seconde ne lit que les comptes déjà rangés, qu\'aucun compte ne reçoit hors de acceptUpdateIncomeCategory(), derrière la première',
		'accounting/journal/lib/PurchaseBook.l.php' => 'lit les comptes rangés par getClassesByIncomeCategory() pour les seules années de IncomeBookLib::getYears(), ouvertes derrière isAncillaryWritable() ou FinancialYear::acceptMicroEntreprise() : la seconde ne lit que les comptes déjà rangés derrière acceptUpdateIncomeCategory(), qui consulte la première',
		'accounting/taxReturn/lib/TaxReturn.l.php' => 'getAncillary() lit les comptes rangés par getClassesByIncomeCategory() et rend l\'état ANCILLARY_NONE, sans rien lire, hors de FinancialYear::acceptAncillaryResult(), qui consulte isAncillaryWritable()',
		'accounting/overview/lib/AncillaryResult.l.php' => 'lit les comptes rangés par getClassesByIncomeCategory() pour l\'onglet, le document et la route du résultat de l\'activité annexe, que FinancialYear::acceptAncillaryResult() n\'ouvre que derrière isAncillaryWritable()',
		'accounting/overview/page/index.p.php' => 'pose canUpdateIncomeCategory dans la branche de l\'onglet du résultat de l\'activité annexe, que HeaderUi::getCategories() n\'offre que si FinancialYear::acceptAncillaryResult(), qui consulte isAncillaryWritable() : hors de lui, l\'adresse retombe sur la synthèse',
		'accounting/financialYear/module/Income.m.php' => 'module généré, déclare la colonne incomeCategory de la saisie d\'une année',
		'accounting/financialYear/page/income.p.php' => 'chaque route se valide par acceptCreate(), qui consulte isAncillaryWritable() par Income::acceptWrite() : nommée en chaîne dans validate, elle n\'est pas un jeton que le balayage reconnaît. Hors de la porte, Income::acceptWrite() n\'ouvre que la saisie agricole (IncomeLib::isAgriculturalWritable()), qui ne lit aucun compte rangé',
		'accounting/financialYear/ui/Income.u.php' => 'affiche le panneau que financialYear/income ne sert que derrière Income::acceptCreate(), qui consulte isAncillaryWritable() ; hors de la porte, IncomeLib::getCategories() ne lui donne que la ligne agricole de IncomeLib::isAgriculturalWritable(), qui ne lit aucun compte rangé',
		'accounting/overview/ui/AncillaryResult.u.php' => 'lit canUpdateIncomeCategory, que index.p.php ne pose que dans l\'onglet ouvert par FinancialYear::acceptAncillaryResult(), derrière isAncillaryWritable()',
		'accounting/asset/module/Ancillary.m.php' => 'module généré, déclare la colonne incomeCategory de l\'affectation d\'une immobilisation',
		'accounting/asset/module/Ancillary.e.php' => 'acceptWrite() consulte FinancialYear::acceptAncillaryResult(), qui passe par isAncillaryWritable() : la porte se lit en chaîne, pas comme un jeton que le balayage reconnaît',
		'accounting/asset/lib/Ancillary.l.php' => 'n\'écrit que derrière Ancillary::acceptCreate() ; la recopie et les suppressions ne font que suivre les lignes déjà posées derrière elle, et hors de la porte il n\'y en a aucune',
		'accounting/asset/page/ancillary.p.php' => 'chaque route se valide par acceptCreate(), qui consulte isAncillaryWritable() par Ancillary::acceptWrite() : nommée en chaîne dans validate, elle n\'est pas un jeton que le balayage reconnaît',
		'accounting/asset/ui/Ancillary.u.php' => 'affiche le panneau que asset/ancillary ne sert que derrière Ancillary::acceptCreate(), et la ligne de la fiche que index.p.php ne pose que derrière FinancialYear::acceptAncillaryResult()',
		'accounting/asset/ui/Alert.u.php' => 'porte les messages des refus et des succès de Ancillary, qui ne se lèvent que derrière Ancillary::acceptCreate()',
		'internal/data/lib/Migrate.l.php' => 'do296 lit le type de la colonne incomeCategory pour ne reconstruire que les tables qui n\'ont pas encore la catégorie : une migration de schéma, qui ne lit ni n\'écrit aucune ligne',
	];

	/**
	 * Les fichiers PHP du dépôt hors tests, sans cette sentinelle : ses constantes portent les symboles
	 * qu'elle cherche.
	 *
	 * @return array<string, string>
	 */
	private function getPhpFiles(): array {

		$files = [];

		foreach(\dev\SentinelLib::getFiles('.php') as $file => $path) {

			if(
				str_contains($file, '/test/') or
				str_contains($file, '/nodejs/')
			) {
				continue;
			}

			$files[$file] = $path;

		}

		return $files;

	}

	/**
	 * Les lignes d'un code qui citent un symbole, et si la porte y est consultée. Les commentaires sont
	 * retirés par `SentinelLib::getTokens()` : une mention dans un docblock ne change aucun comportement.
	 *
	 * @return array{0: int[], 1: bool}
	 */
	private function scan(string $code): array {

		$lines = [];
		$gated = FALSE;

		foreach(\dev\SentinelLib::getTokens($code) as [$type, $text, $line]) {

			if(in_array($text, self::GATES, TRUE)) {
				$gated = TRUE;
				continue;
			}

			foreach(self::SYMBOLS as $symbol) {

				if(stripos($text, $symbol) !== FALSE) {
					$lines[] = $line;
					break;
				}

			}

		}

		return [array_values(array_unique($lines)), $gated];

	}

	public function testEveryUseIsGatedOrDeclared(): void {

		$ungated = [];
		$files = $this->getPhpFiles();

		foreach($files as $file => $path) {

			[$lines, $gated] = $this->scan(file_get_contents($path));

			if($lines === [] or $gated or array_key_exists($file, self::EXEMPT)) {
				continue;
			}

			$ungated[] = $file.':'.implode(',', $lines);

		}

		// Un plancher : si le balayage ne lisait plus rien, la liste serait vide et le test vert
		$this->assertTrue(count($files) > 1000, 'le balayage a lu '.count($files).' fichiers, il en lisait plus de 1000');

		$this->assertEquals([], $ungated, 'cite un symbole de l\'activité annexe sans passer par Account::isAncillaryOpen() ni isAncillaryWritable(), ni exemption déclarée dans AncillaryGateSentinel::EXEMPT : '.implode(' · ', $ungated));

	}

	/**
	 * Sans ce sens, une exemption survivrait au fichier qu'elle couvrait, et couvrirait demain une lecture
	 * que personne n'a relue.
	 */
	public function testEveryExemptionStillMatches(): void {

		$files = $this->getPhpFiles();
		$filesAll = \dev\SentinelLib::getFiles('.php', tracked: FALSE);
		$stale = [];

		foreach(self::EXEMPT as $file => $reason) {

			// Un fichier neuf du chantier n'est pas encore suivi par git : son exemption part avec lui au push
			if(array_key_exists($file, $files) === FALSE and array_key_exists($file, $filesAll)) {
				continue;
			}

			if(array_key_exists($file, $files) === FALSE) {
				$stale[] = $file.' · fichier introuvable';
				continue;
			}

			[$lines, $gated] = $this->scan(file_get_contents($files[$file]));

			if($lines === []) {
				$stale[] = $file.' · ne cite plus aucun symbole';
			} else if($gated) {
				$stale[] = $file.' · consulte la porte, l\'exemption ne sert plus';
			}

		}

		$this->assertEquals([], $stale, 'exemption de AncillaryGateSentinel::EXEMPT qui ne décrit plus rien, à retirer de la déclaration : '.implode(' · ', $stale));

	}

	public function testScanKnowsHowToFind(): void {

		[$lines, $gated] = $this->scan('<?php $e[\'incomeCategory\'] = $x; Account::model()->whereIncomeCategory(NULL);');
		$this->assertEquals([1], $lines, 'la catégorie est vue, une fois par ligne');
		$this->assertFalse($gated, 'sans appel à la porte');

		[$lines, $gated] = $this->scan("<?php\n\$c = \\account\\AncillaryMoveLib::getByFinancialYear(\$e);\nif(Account::isAncillaryWritable()) {}");
		$this->assertEquals([2], $lines, 'le déplacement est vu à sa ligne');
		$this->assertTrue($gated, 'et la porte est consultée');

		[$lines, $gated] = $this->scan('<?php // incomeCategory hasAncillaryActivity AncillaryMove
$category = $eSale[\'category\'];');
		$this->assertEquals([], $lines, 'un commentaire ne compte pas, ni une autre catégorie');
		$this->assertFalse($gated);

	}

}
?>
