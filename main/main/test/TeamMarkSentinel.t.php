<?php
namespace main;

/**
 * Le code publié ne renvoie pas à l'outillage de l'équipe, que personne hors d'elle ne peut ouvrir
 * (décidé le 2026-12-09, avant la première publication).
 *
 * **De quoi c'est l'inventaire.** Les lignes de chaque fichier publié, c'est-à-dire suivi par git et
 * hors de `MainSetting::EXPORT_PRIVATE_PATHS`, toutes extensions sauf les binaires, qui portent l'une
 * de trois marques (sans git, tout fichier du disque hors de `SentinelLib::EXCLUDED`) :
 * - un lien vers `claude.ai`, une planche ou une page publiée par une session, privée par construction ;
 * - un lien vers une planche servie sur le poste d'une session, `127.0.0.1:8750` ou `localhost:8750` ;
 * - un chemin sous `.claude/state/`, dossier d'état gitignoré que ni l'export ni un autre poste
 *   n'emportent ; le chemin qui décrit la convention par un segment entre chevrons
 *   (`.claude/state/<chantier>/recap.html`) ne désigne aucun fichier et passe, comme dans
 *   `dev\StatePathSentinel` ;
 * - le nom d'un poste de l'équipe, la machine où une session travaille ;
 * - le nom d'une session de l'équipe, ou d'un rôle qui en tient une (décidé le 2026-12-12), qui signe un arbitrage, une recette ou un
 *   relevé que personne hors d'elle ne peut relire ;
 * - un chemin sous `.claude/skills/` vers un fichier que le kit publié n'emporte pas : le kit ne publie
 *   que le `SKILL.md` des skills de `KIT_SKILLS` et les annexes `.md` posées à côté de lui ; le chemin
 *   qui nomme le skill par un segment entre
 *   chevrons ou par `*` passe.
 *
 * Ce qui fait foi est le fichier publié : une ligne relevée se réécrit sans la marque, en gardant ce
 * qu'elle appuie. Une décision se cite par sa date, une mesure par sa valeur et sa commande, sur place.
 * TEAM_MARKS ne déclare que ce qui ne peut pas se réécrire, avec sa raison, et ne peut que baisser.
 * Une citation que `dev\StatePathSentinel` garde parce qu'elle est le seul support de ce qu'elle
 * appuie ne se garde pas dans un fichier publié : ce qu'elle porte entre dans le commentaire, ou le
 * fichier devient privé.
 * Les mots « chantier » et « lot », et le nom d'un lot ou d'une planche, restent permis : ils situent
 * une décision sans nommer qui l'a prise.
 *
 * Les noms des postes ne s'écrivent pas ici, puisque ce fichier est publié : STATIONS porte leur
 * empreinte, `substr(hash('sha256', <nom en minuscules>), 0, 16)`, et un poste neuf y ajoute la sienne.
 * Chaque suite de quatre à douze lettres sans accent, qu'aucune autre lettre ne touche, est comparée
 * à ces empreintes, sans égard à la casse : un nom collé à un chiffre ou à un souligné est lu.
 * Les noms des sessions suivent la même règle dans SESSIONS : chaque mot fait de segments liés par
 * des tirets, accents compris, qu'aucune lettre, chiffre, souligné ou tiret ne touche, est comparé en
 * minuscules par chacun de ses préfixes d'au moins deux segments, et une session neuve y ajoute
 * l'empreinte de son nom. Un nom de session ne se compare que s'il commence par une majuscule suivie
 * d'au plus trois lettres (`X-Exemple`, `XyZ-Exemple-Suite`) : écrit en minuscules, il est souvent un
 * mot courant. Le nom d'un rôle qui tient une session, écrit comme son skill, a son empreinte dans
 * ROLES et se compare quelle que soit sa forme (`role-exemple`, `Role-exemple`).
 *
 * Ce que la lecture ne voit pas, et qui reste à la charge de la relecture : un poste ou une session
 * qui n'a pas son empreinte, un nom de poste collé à une autre lettre, un nom de session coupé par un
 * retour à la ligne, un skill de `.claude/skills/` cité sans son chemin, un chemin d'état qui porte
 * un segment entre chevrons après un segment concret, un lien vers une autre adresse privée de
 * l'équipe ou une page locale servie sur un autre port, un chemin assemblé par concaténation ou cité
 * sans son préfixe `.claude/`, et le contenu des binaires et des dossiers que `SentinelLib::EXCLUDED` écarte
 * (`nodejs`, `vendor`). Ce fichier n'est pas lu : ses motifs et ses fixtures écrivent les formes
 * qu'il refuse.
 *
 * Lancement : dev/test package=main file=TeamMarkSentinel
 */
class TeamMarkSentinelTest extends \dev\SentinelTest {

	const RULE = 'teamMark';

	/**
	 * Empreintes des noms des postes de l'équipe.
	 */
	const STATIONS = [
		'8d6f6c6303f5b25f',
		'8b6744a0e2388fd7',
		'b8840491b4e46b17',
		'98649d34469eb56d',
		'd2c2587d9a300b3c',
	];

	/**
	 * Empreintes des noms des sessions de l'équipe, en minuscules.
	 */
	const SESSIONS = [
		'0396df02a1397197', '0a37a6751034d54a', '0a5a1b90d9e1fd70', '0c161473cf809e40', '0c3a1e8275031964', '0ca1d534658534c0',
		'0ef231f3eb790ab8', '12ce2f385dd88e15', '165fa36593fc12da', '1774bd3334a866f7', '1e3eed100a3a21e9', '22905ddbde7ca197',
		'2408a4ce4163d7fe', '2478538f55de7eec', '25579f792f926bb0', '286de923c9320399', '2aab166877ec28cf', '2b410bb3ec262a0e',
		'2c6afb67818e8063', '2f61a83234aa24d3', '323344782da947f9', '335244c527561511', '35e455e3fa4d6841', '372c6ef239a016b4',
		'37ff1ebc18aab43b', '383c1b123cd0a8e5', '3977bc36f27e867e', '3ae79c33ee156479', '3b911e7983f0f1fa', '3bada7a8d679770d',
		'3c43855d56e6e5a4', '3ccabd1f58256fc0', '4011da27c3a60472', '4121de8e0450a7d9', '41b55f09b9ae3958', '42eb06ae22ae9223',
		'436f5fdf1dc502bb', '439ae5e1c70fe75c', '44f87ef6a97fd4a1', '460a32f391e0292f', '47d662582fb813fd', '4acb2765ddfe9a18',
		'4dd902c2952afc09', '4e5d97e6b4d204a5', '4fef388ff0fcf467', '4ff808fd5844144c', '517e45dfd01b4f04', '52dd354c43660d0e',
		'547e5f4079e62222', '548fdebdf64c2161', '551f01844d9b79ca', '561811a154154afc', '570941b5ffe4c342', '5950fe13002c9083',
		'59d840287cb2b556', '5c271930ace6f4ac', '5c3e01755dc5f311', '5cd76a558fb253fc', '5d46ad3f3b3cd286', '606af0b8b69b00b4',
		'619a571bd6aa45b1', '62cc07ccd3c5bd8e', '62f39dacc4da2edb', '658fdb7ad6741dde', '698630070e88d12c', '6dba87482f354652',
		'722113147bab98a5', '80fdadd1bd021219', '82c7ba45b234079f', '83dad05f3efddcf7', '883cd1cc38edce73', '89087dfc10d09394',
		'8b20880628e45dc9', '8f80a1984a8adc82', '917bfd99d1ca1e16', '935853193060414e', '97b674df55da6c2f', '9a3683896a2ed5a9',
		'a1dd725e4795a3c7', 'a2e0c8ec59cc7960', 'a705b95f3d3e2881', 'a7947f20f531bf07', 'a9cea3ee6757093b', 'aac3a6aa61d1270f',
		'ad2a5ed7764a61c7', 'adee2cfc153a5132', 'aea444c0465caea2', 'af8c89a8373e6e03', 'b077d8f6a9ae5ae3', 'b10b9cf009eb0969',
		'b1c484bc3f6ea1ba', 'b377c529d72ec3c6', 'b55660270d75cb47', 'b5c53b9c646969a4', 'b5ee7b7b376f115a', 'b721c5336366f362',
		'b98fee0e7b5571f6', 'be672c88a63310fd', 'bee65b9c95bf1bdb', 'c19e456eac386dfb', 'c1d157d90a2e5bcf', 'c21fd9039490ead9',
		'c59e7ebaede08828', 'c80f8f39edcbea3a', 'cc6d17ddf2248066', 'cd4b9bef98fdbda7', 'cfa11bfd6a72617a', 'd2e96b4acdca9ee4',
		'd5f9fc584b6f441f', 'd79b711437ef7e43', 'd99549ec587a4c92', 'da3ca03ce8fb88e4', 'dc4f11cd90bdada8', 'df1866bf6d93d155',
		'dfe326e07e516be8', 'e14f5b1abe7d6b8c', 'e1842d93357287b0', 'e2ff9e2b82c21825', 'e45462f53b11b0cb', 'e4a71658208f1d7a',
		'e58495cd532523da', 'e6649b8b6dc135b9', 'e71673a5721b7f80', 'e7d0d1a762c7ed9a', 'e7f5f728b7c0b9ce', 'eab74a2f77ac5c9c',
		'eb1e3d0570d70644', 'eb9b577e00dae1a4', 'efa0046ee3ad773e', 'eff36f1dc9990176', 'fa87075a59c8fc3c', 'fcae5e533c1aa7f2',
		'feea44d2813f9672', 'ff95a5995bfbf1b6', 'ffb6776192e8f330',
	];

	/**
	 * Empreintes des noms des rôles qui tiennent une session, en minuscules.
	 */
	const ROLES = ['fbf1832d6fbdb906'];

	/**
	 * Les skills dont le kit publié emporte le `SKILL.md` sous `.claude/skills/`, avec les annexes `.md`
	 * posées à côté de lui, et rien d'autre : un chemin vers ces fichiers s'ouvre. La liste du kit fait foi, celle-ci la suit.
	 */
	const KIT_SKILLS = ['architecte', 'codeur', 'contribuer', 'essayer', 'relecteur', 'revue-pr', 'ui'];

	const LINK = '#\bclaude\.ai\b|\b(127\.0\.0\.1|localhost):8750\b#i';

	const STATE = '#\.claude/state(?![\w-])[\w./<>-]*#';

	const WORD = '/(?<!\p{L})[a-z]{4,12}(?!\p{L})/iu';

	const SESSION = '/(?<![\p{L}\d_-])\p{L}[\p{L}\d]*(?:-[\p{L}\d]+)+(?![\p{L}\d_-])/u';

	const SESSION_SHAPE = '/^[A-Z][A-Za-z]{0,3}-/';

	const SKILL = '#\.claude/skills/([a-z0-9][\w-]*)(/[\w./-]*)?#';

	/**
	 * Lignes à marque par fichier publié, chaque entrée avec la raison pour laquelle elle ne se
	 * réécrit pas. Une ligne de plus échoue en nommant ses lignes, une de moins demande de baisser.
	 */
	const TEAM_MARKS = [
		// Le kit publié sous `.claude/` range ses états dans ce dossier, que la ligne garde hors de git.
		'.gitignore' => 1,
		// Ses ancres pointent dans le dossier d'état et dans les skills de l'équipe : sa règle, son témoin et
		// sa déclaration les nomment.
		'framework/dev/test/AnchorSentinel.t.php' => 17,
		// Le dossier d'état est son sujet : sa règle, son motif et ses fixtures l'écrivent.
		'framework/dev/test/StatePathSentinel.t.php' => 9,
		// Le nettoyage garde les structures qu'un chantier ouvert cite encore, en lisant le dossier d'état.
		'internal/data/lib/CleanTestStructure.l.php' => 3,
	];

	public function init() {

		$own = substr(__FILE__, strlen(\dev\SentinelLib::getRoot()) + 1);

		foreach(\dev\SentinelLib::getFiles('') as $file => $path) {

			if($file === $own or MainSetting::isExportPrivate($file)) {
				continue;
			}

			$content = file_get_contents($path);

			if(str_contains(substr($content, 0, 8000), "\0")) {
				continue;
			}

			$this->addFound(self::RULE, $file, self::findMarks($content, self::STATIONS, self::SESSIONS, self::ROLES));

		}

	}

	/**
	 * Les numéros des lignes qui portent une marque.
	 *
	 * @param string[] $stations
	 * @param string[] $sessions
	 * @param string[] $roles
	 * @return int[]
	 */
	private static function findMarks(string $content, array $stations, array $sessions = [], array $roles = []): array {

		$words = [];

		if(preg_match_all(self::WORD, $content, $matches)) {

			foreach(array_unique(array_map('strtolower', $matches[0])) as $word) {
				if(in_array(substr(hash('sha256', $word), 0, 16), $stations, TRUE)) {
					$words[] = $word;
				}
			}

		}

		$hasLink = (stripos($content, 'claude.ai') !== FALSE or str_contains($content, ':8750'));
		$hasState = str_contains($content, '.claude/state');
		$hasSkill = str_contains($content, '.claude/skills/');
		$hasSession = (($sessions !== [] or $roles !== []) and preg_match(self::SESSION, $content) === 1);

		if($words === [] and $hasLink === FALSE and $hasState === FALSE and $hasSkill === FALSE and $hasSession === FALSE) {
			return [];
		}

		$station = ($words === []) ? NULL : '/(?<!\p{L})('.implode('|', $words).')(?!\p{L})/iu';

		$lines = [];

		foreach(explode("\n", $content) as $position => $line) {

			if(
				($hasLink and preg_match(self::LINK, $line)) or
				($hasState and self::hasStatePath($line)) or
				($hasSkill and self::hasSkillPath($line)) or
				($hasSession and self::hasSession($line, $sessions, $roles)) or
				($station !== NULL and preg_match($station, $line))
			) {
				$lines[] = $position + 1;
			}

		}

		return $lines;

	}

	private static function hasStatePath(string $line): bool {

		preg_match_all(self::STATE, $line, $matches);

		foreach($matches[0] as $path) {
			if(str_contains($path, '<') === FALSE) {
				return TRUE;
			}
		}

		return FALSE;

	}

	private static function hasSkillPath(string $line): bool {

		preg_match_all(self::SKILL, $line, $matches);

		foreach($matches[1] as $position => $skill) {
			if(in_array($skill, self::KIT_SKILLS, TRUE) === FALSE or preg_match('#^(/([\w-]+\.md)?)?$#', $matches[2][$position]) !== 1) {
				return TRUE;
			}
		}

		return FALSE;

	}

	/**
	 * @param string[] $sessions
	 * @param string[] $roles
	 */
	private static function hasSession(string $line, array $sessions, array $roles): bool {

		preg_match_all(self::SESSION, $line, $matches);

		foreach($matches[0] as $word) {

			$names = (preg_match(self::SESSION_SHAPE, $word) === 1) ? array_merge($sessions, $roles) : $roles;
			$segments = explode('-', mb_strtolower($word));

			for($length = 2; $length <= count($segments); $length++) {
				if(in_array(substr(hash('sha256', implode('-', array_slice($segments, 0, $length))), 0, 16), $names, TRUE)) {
					return TRUE;
				}
			}

		}

		return FALSE;

	}

	public function testDetector(): void {

		$stations = [substr(hash('sha256', 'tournesol'), 0, 16)];

		$contents = <<<'TEXTE'
			Planche : https://claude.ai/code/artifact/0000, validée le 2026-12-09.
			Le récapitulatif vit dans `.claude/state/<chantier>/recap.html`, sans date.
			Mesuré dans .claude/state/exemple/mesure.md le même jour.
			Relevé sur Tournesol le 2026-10-25.
			Le tournesolier et le mot tournesols ne sont pas des postes.
			`hostname -s | grep -qx tournesol`
			Un dossier seul : .claude/state et rien de plus.
			Le lot 3 du chantier, planche M-Exemple, passe.
			Une machine nommée tournesol_2.
			Une machine nommée 2tournesol.
			Une adresse claude.ai sans barre.
			Planche : http://127.0.0.1:8750/exemple/ (piste A), ou http://localhost:8750/exemple/.
			Une page locale sur http://127.0.0.1:8080/ passe.
			TEXTE;

		$this->assertEquals([1, 3, 4, 6, 7, 9, 10, 11, 12], self::findMarks($contents, $stations), 'lien, chemin d\'état concret et nom de poste, sans le chemin à chevrons, les mots voisins ni les marques permises');
		$this->assertEquals([], self::findMarks("Relevé sur Tournesol le 2026-10-25.\n", []), 'un poste sans empreinte n\'est pas vu');

		$sessions = [substr(hash('sha256', 'e-exemple'), 0, 16), substr(hash('sha256', 'v-essai'), 0, 16), substr(hash('sha256', 'cdp-exemple'), 0, 16), substr(hash('sha256', 'e-écureuil'), 0, 16)];
		$roles = [substr(hash('sha256', 'superviseur-exemple'), 0, 16)];

		$contents = <<<'TEXTE'
			Arbitrage de E-Exemple du 12/10.
			(V-Essai, 2026-10-05) : la règle.
			Relevé par E-EXEMPLE, en capitales.
			Le lot E-Exemple-Suite, préfixe d'une session.
			La planche M-Exemple et le lot E-Autre passent.
			Un mot collé, XE-Exemple ou E-Exemple2, passe.
			Le catalogue E-Phy passe.
			Exporté par .claude/skills/3d/export.py.
			Arbitrage de CdP-Exemple du 21/10.
			Décision reprise (E-Écureuil, 03/12).
			Avis de superviseur-exemple du 06/12.
			Repris par Superviseur-Exemple, majuscules en tête.
			La formation e-exemple, mot courant en minuscules, passe.
			Le script de .claude/skills/codeur/outil.py n'est pas publié.
			La grille de `.claude/skills/relecteur/SKILL.md`, publiée par le kit, passe.
			Chaque `.claude/skills/<nom>/SKILL.md` et `.claude/skills/*/SKILL.md` passent.
			L'annexe `.claude/skills/ui/conventions.md`, publiée avec son skill, passe.
			Le fichier `.claude/skills/ui/outils/sonde.md`, rangé plus bas, n'est pas publié.
			TEXTE;

		$this->assertEquals([1, 2, 3, 4, 8, 9, 10, 11, 12, 14, 18], self::findMarks($contents, [], $sessions, $roles), 'nom de session, quelle que soit sa casse ou sa suite, nom de rôle sous chaque casse, même hors de la forme d\'une session, et chemin d\'un skill que le kit n\'emporte pas, sans les noms voisins ni les skills publiés');
		$this->assertEquals([], self::findMarks("Arbitrage de E-Exemple du 12/10.\n", []), 'une session sans empreinte n\'est pas vue');

	}

	public function testTeamMarks(): void {
		$this->assertRatchet(self::RULE, self::TEAM_MARKS, 'marque de l\'outillage de l\'équipe dans un fichier publié (lien claude.ai, planche locale, chemin de .claude/state ou d\'un skill que le kit n\'emporte pas, nom de poste ou de session) : la réécrire sans elle, une décision citée par sa date, une mesure par sa valeur');
	}

}
?>
