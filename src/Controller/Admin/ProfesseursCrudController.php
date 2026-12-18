<?php

namespace App\Controller\Admin;

use App\Controller\Admin\Filter\CustomEditionFilter;
use App\Entity\Edition;
use App\Entity\Equipesadmin;
use App\Entity\Professeurs;
use DateTime;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\ORM\Query\Parameter;
use Doctrine\ORM\QueryBuilder;
use Doctrine\Persistence\ManagerRegistry;
use EasyCorp\Bundle\EasyAdminBundle\Collection\FieldCollection;
use EasyCorp\Bundle\EasyAdminBundle\Collection\FilterCollection;
use EasyCorp\Bundle\EasyAdminBundle\Config\Action;
use EasyCorp\Bundle\EasyAdminBundle\Config\Actions;
use EasyCorp\Bundle\EasyAdminBundle\Config\Crud;
use EasyCorp\Bundle\EasyAdminBundle\Config\Filters;
use EasyCorp\Bundle\EasyAdminBundle\Controller\AbstractCrudController;
use EasyCorp\Bundle\EasyAdminBundle\Dto\EntityDto;
use EasyCorp\Bundle\EasyAdminBundle\Dto\SearchDto;
use EasyCorp\Bundle\EasyAdminBundle\Field\EmailField;
use EasyCorp\Bundle\EasyAdminBundle\Field\IntegerField;
use EasyCorp\Bundle\EasyAdminBundle\Field\TextField;
use EasyCorp\Bundle\EasyAdminBundle\Orm\EntityRepository;
use EasyCorp\Bundle\EasyAdminBundle\Provider\AdminContextProvider;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\String\Slugger\AsciiSlugger;
use Symfony\Component\String\UnicodeString;

class ProfesseursCrudController extends AbstractCrudController
{

    private RequestStack $requestStack;
    private AdminContextProvider $adminContextProvider;
    private ManagerRegistry $doctrine;

    public function __construct(RequestStack $requestStack, AdminContextProvider $adminContextProvider, ManagerRegistry $doctrine)
    {
        $this->requestStack = $requestStack;;
        $this->adminContextProvider = $adminContextProvider;
        $this->doctrine = $doctrine;
    }

    public static function getEntityFqcn(): string
    {
        return Professeurs::class;
    }

    public function configureCrud(Crud $crud): Crud
    {
        $session = $this->requestStack->getSession();
        $exp = new UnicodeString('<sup>e</sup>');
        $repositoryEdition = $this->doctrine->getRepository(Edition::class);
        $edition = $session->get('edition');
        $editionEd = $edition->getEd();
        if (new Datetime('now') < $session->get('edition')->getDateouverturesite()) {
            $edition = $repositoryEdition->findOneBy(['ed' => $edition->getEd() - 1]);
            $editionEd = $edition->getEd();
        }
        $crud->setPageTitle('index', 'Liste des professeurs de la ' . $editionEd . $exp . ' édition ');
        if (isset($_REQUEST['filters']['edition'])) {
            $editionId = $_REQUEST['filters']['edition'];
            $editionEd = $repositoryEdition->findOneBy(['id' => $editionId]);
            $crud->setPageTitle('index', 'Liste des professeurs de la ' . $editionEd . $exp . ' édition ');
        }
        return $crud
            ->showEntityActionsInlined()
            ->overrideTemplates(['crud/index' => 'bundles/EasyAdminBundle/indexProfesseur.html.twig',])
            ->setPageTitle(Crud::PAGE_DETAIL, 'Professeur')
            ->setSearchFields(['id', 'lettre', 'numero', 'titreProjet', 'nomLycee', 'denominationLycee', 'lyceeLocalite', 'lyceeAcademie', 'prenomProf1', 'nomProf1', 'prenomProf2', 'nomProf2', 'uai', 'contribfinance', 'origineprojet', 'recompense', 'partenaire', 'description'])
            ->setPaginatorPageSize(50);

        //->overrideTemplates(['layout' => 'bundles/EasyAdminBundle/list_profs.html.twig',]);


    }

    public function configureActions(Actions $actions): Actions
    {
        $session = $this->requestStack->getSession();
        $edition = $session->get('edition');
        $editionId = $edition->getId();
        $repositoryEdition = $this->doctrine->getRepository(Edition::class);
        if (new Datetime('now') < $session->get('edition')->getDateouverturesite()) {
            $edition = $repositoryEdition->findOneBy(['ed' => $edition->getEd() - 1]);
            $editionId = $edition->getId();
        }
        if (isset($_REQUEST['filters']['edition'])) {

            $editionId = $_REQUEST['filters']['edition'];
        }

        $session->set('professeurs_export_edition', $editionId);

        $tableauexcel = Action::new('profs_tableau_excel', 'Créer un tableau excel des professeurs de l\'édition', 'fas fa-columns')
            ->linkToCrudAction('editer_tableau_excel')
            ->createAsGlobalAction();
        //->displayAsButton()->setCssClass('btn btn-primary');
        $session->set('professeurs_export_selectionnes', ['idEdition' => $editionId, 'sel' => true]);
        $tableauexcelsel = Action::new('profs_tableau_excel_sel', 'Créer un tableau excel des professeurs sélectionnés de l\'édition', 'fas fa-columns')
            ->linkToCrudAction('exporterProfesseursSelectionnes')
            ->createAsGlobalAction();
        $session->set('professeurs_export_non_selectionnes', ['idEdition' => $editionId, 'sel' => false]);
        $tableauexcelnonsel = Action::new('profs_tableau_excel_non-sel', 'Créer un tableau excel des professeurs non sélectionnés de l\'édition', 'fas fa-columns')
            ->linkToCrudAction('exporterProfesseursNonSelectionnes')
            ->createAsGlobalAction();
        $session->set('professeurs_mailing_edition', $editionId);
        $tableauexcelmailing = Action::new('profs_tableau_excel_mailing', 'Créer un tableau excel des professeurs de l\'édition pour mailings info centrecia en octobre', 'fas fa-columns')
            ->linkToCrudAction('editer_tableau_excel_mailing')
            ->createAsGlobalAction();
        $tableauexcelmailingTous = Action::new('profs_tableau_excel_mailing_Tous', 'Créer un tableau excel de tous les  professeurs inscrits sur Olymphys pour mailings', 'fas fa-columns')
            ->linkToCrudAction('editer_tableau_excel_mailing_Tous')
            ->createAsGlobalAction();
        return $actions
            ->add(Crud::PAGE_INDEX, Action::DETAIL)
            ->add(Crud::PAGE_INDEX, $tableauexcel)
            ->add(Crud::PAGE_INDEX, $tableauexcelsel)
            ->add(Crud::PAGE_INDEX, $tableauexcelnonsel)
            ->add(Crud::PAGE_INDEX, $tableauexcelmailing)
            ->add(Crud::PAGE_INDEX, $tableauexcelmailingTous)
            ->remove(Crud::PAGE_INDEX, Action::NEW)
            ->remove(Crud::PAGE_INDEX, Action::EDIT)
            ->remove(Crud::PAGE_DETAIL, Action::EDIT)
            ->remove(Crud::PAGE_INDEX, Action::DELETE)
            ->remove(Crud::PAGE_DETAIL, Action::DELETE)
            ->update('index', Action::DETAIL, function (Action $action) {
                return $action->setIcon('fa fa-eye')->setLabel(false);
            });

    }

    public function exporterProfesseursSelectionnes()
    {
        $parameters = $this->requestStack->getSession()->get('professeurs_export_selectionnes');

        return $this->editer_tableau_excel_sel($parameters['idEdition'], $parameters['sel']);
    }

    public function exporterProfesseursNonSelectionnes()
    {
        $parameters = $this->requestStack->getSession()->get('professeurs_export_non_selectionnes');

        return $this->editer_tableau_excel_sel($parameters['idEdition'], $parameters['sel']);
    }

    public function configureFields(string $pageName): iterable
    {
        $nom = IntegerField::new('user.nom', 'nom');
        $prenom = TextField::new('user.prenom', 'Prénom');
        $nomLycee = TextField::new('user.uaiId.nom', 'Lycée');
        $lyceeLocalite = TextField::new('user.uaiId.commune', 'Ville');
        $lyceeAcademie = TextField::new('user.uaiId.academie', 'Académie');
        $uai = TextField::new('user.uai', 'Code UAI');
        $equipes = IntegerField::new('equipesstring', 'Equipes');
        $telephone = TextField::new('user.phone', 'Téléphone');
        $mail = EmailField::new('user.email', 'Mail');
        $adresse = TextField::new('user.adresse', 'Adresse');
        $ville = TextField::new('user.ville', 'Ville');
        $code = TextField::new('user.code', 'CP');
        if (Crud::PAGE_INDEX === $pageName) {
            return [$prenom, $nom, $nomLycee, $lyceeLocalite, $lyceeAcademie, $uai, $equipes];
        } elseif (Crud::PAGE_DETAIL === $pageName) {
            return [$prenom, $nom, $nomLycee, $lyceeLocalite, $lyceeAcademie, $uai, $equipes, $mail, $telephone, $adresse, $code, $ville];
        } elseif (Crud::PAGE_NEW === $pageName) {
            return [$prenom, $nom, $nomLycee, $lyceeLocalite, $lyceeAcademie, $uai, $equipes];
        } elseif (Crud::PAGE_EDIT === $pageName) {
            return [$prenom, $nom, $nomLycee, $lyceeLocalite, $lyceeAcademie, $uai, $equipes];
        }
    }

    public function configureFilters(Filters $filters): Filters
    {
        return $filters
            ->add(CustomEditionFilter::new('edition'));

    }

    public function createIndexQueryBuilder(SearchDto $searchDto, EntityDto $entityDto, FieldCollection $fields, FilterCollection $filters): QueryBuilder
    {
        $session = $this->requestStack->getSession();
        $context = $this->adminContextProvider->getContext();
        $repositoryEdition = $this->doctrine->getRepository(Edition::class);

        if (!isset($_REQUEST['filters'])) {
            $edition = $repositoryEdition->findOneBy(['id' => $session->get('edition')->getId()]);//afin de charger l'objet $edition

            if (new Datetime('now') < $session->get('edition')->getDateouverturesite()) {
                $edition = $repositoryEdition->findOneBy(['ed' => $edition->getEd() - 1]);
            }
        } else {
            if (isset($_REQUEST['filters']['edition'])) {

                $idEdition = $_REQUEST['filters']['edition'];
                $edition = $repositoryEdition->findOneBy(['id' => $idEdition]);
                $session->set('titreedition', $edition);
            }


        }
        $qb = $this->doctrine->getRepository(Professeurs::class)->createQueryBuilder('p')
            ->leftJoin('p.equipes', 'eq')
            ->where('eq.edition =:edition')
            ->setParameter('edition', $edition)
            ->leftJoin('p.user', 'u')
            ->orderBy('u.nom', 'ASC');;
        $this->set_equipeString($edition, $qb);
        return $qb;
    }

    public function set_equipeString($edition, $qb)
    {//Equipesstring est un champ à contenu variable destiné à l'affichage des équipes d'un prof pour une session dans l'admin
        $em = $this->doctrine->getManager();
        $repositoryEquipes = $this->doctrine->getRepository(Equipesadmin::class);
        $listProfs = $qb->getQuery()->getResult();

        if ($listProfs != null) {
            foreach ($listProfs as $prof) {
                $equipestring = '';
                $equipes = $repositoryEquipes->createQueryBuilder('e')
                    ->where('e.edition =:edition')
                    ->setParameter('edition', $edition)
                    ->andWhere('e.inscrite = 1')
                    ->andWhere('e.idProf1 =:user OR e.idProf2 =:user')
                    ->setParameter('user', $prof->getUser())
                    ->getQuery()->getResult();

                if ($equipes != null) {
                    foreach ($equipes as $equipe) {
                        if ($equipe->getIdProf1() == $prof->getUser()) {
                            $encad = '(prof1)';
                        }
                        if ($equipe->getIdProf2() == $prof->getUser()) {
                            $encad = '(encadrant2)';
                        }


                        $slugger = new AsciiSlugger();
                        $nom_equipe = $slugger->slug($equipe->getTitreProjet());
                        if (strlen($equipe->getTitreProjet() > 40)) {

                            $nom_equipe = substr($nom_equipe, 0, 40);
                        }
                        $equipestring = $equipestring . $nom_equipe . $encad;
                        if (next($equipes) != null) {
                            $equipestring = $equipestring . ' || ';
                        }
                    }

                    $prof->setEquipesstring($equipestring);
                    $em->persist($prof);
                    $em->flush();
                }
            }

        }


    }

    #[Route("/Professeurs/editer_tableau_excel,{idEdition}", name: "profs_tableau_excel")]
    public function editer_tableau_excel(?int $idEdition = null)
    {
        $idEdition ??= (int)$this->requestStack->getSession()->get('professeurs_export_edition');

        $em = $this->doctrine->getManager();
        $repositoryEdition = $this->doctrine->getRepository(Edition::class);
        $repositoryEquipes = $this->doctrine->getRepository(Equipesadmin::class);
        $edition = $repositoryEdition->findOneBy(['id' => $idEdition]);
        $repositoryProfs = $this->doctrine->getManager()->getRepository(Professeurs::class);

        $queryBuilder = $repositoryProfs->createQueryBuilder('p')
            ->leftJoin('p.equipes', 'eqs')
            ->andWhere('eqs.edition =:edition')
            ->andWhere('eqs.inscrite = 1')
            ->setParameter('edition', $edition)
            ->leftJoin('p.user', 'u')
            ->orderBY('u.nom', 'ASC');
        $listProfs = $queryBuilder->getQuery()->getResult();

        if ($listProfs != null) {
            foreach ($listProfs as $prof) {
                $equipestring = '';

                $equipes = $repositoryEquipes->createQueryBuilder('e')
                    ->where('e.edition =:edition')
                    ->setParameter('edition', $edition)
                    ->andWhere('e.inscrite = 1')
                    ->andWhere('e.idProf1 =:user OR e.idProf2 =:user')
                    ->setParameter('user', $prof->getUser())
                    ->getQuery()->getResult();

                if ($equipes != null) {
                    foreach ($equipes as $equipe) {
                        if ($equipe->getIdProf1() == $prof->getUser()) {
                            $encad = '(prof1)';
                        }
                        if ($equipe->getIdProf2() == $prof->getUser()) {
                            $encad = '(encadrant2)';
                        }
                        $slugger = new AsciiSlugger();
                        $nom_equipe = $slugger->slug($equipe->getTitreProjet());
                        if (strlen($equipe->getTitreProjet() > 40)) {

                            $nom_equipe = $equipe->getNumero() . ' : ' . substr($nom_equipe, 0, 40);
                        }
                        $equipestring = $equipestring . $nom_equipe . $encad;
                        if (next($equipes) != null) {
                            $equipestring = $equipestring . "\n";
                        }
                    }

                    $prof->setEquipesstring($equipestring);
                    $em->persist($prof);
                    $em->flush();
                }
            }
        }


        $spreadsheet = new Spreadsheet();
        $spreadsheet->getProperties()
            ->setCreator("Olymphys")
            ->setLastModifiedBy("Olymphys")
            ->setTitle("OdPF" . $edition->getEd() . "ème édition - professeurs encadrants")
            ->setSubject("PROFESSEURS")
            ->setDescription("Office 2007 XLSX Document pour comité")
            ->setKeywords("Office 2007 XLSX")
            ->setCategory("Test result file");

        $sheet = $spreadsheet->getActiveSheet();
        foreach (['A', 'B', 'C', 'D', 'E', 'F', 'G', 'H', 'I', 'J', 'K', 'L', 'M'] as $letter) {
            $sheet->getColumnDimension($letter)->setAutoSize(true);

        }
        $sheet->setCellValue('A1', 'Professeurs de la ' . $edition->getEd() . 'e' . ' édition');

        $ligne = 2;


        $sheet->setCellValue('A' . $ligne, 'Nom')
            ->setCellValue('B' . $ligne, 'Prénom')
            ->setCellValue('C' . $ligne, 'Adresse')
            ->setCellValue('D' . $ligne, 'Ville')
            ->setCellValue('E' . $ligne, 'Code Postal')
            ->setCellValue('F' . $ligne, 'Courriel')
            ->setCellValue('G' . $ligne, 'téléphone')
            ->setCellValue('H' . $ligne, 'Code UAI')
            ->setCellValue('I' . $ligne, 'Lycée')
            ->setCellValue('J' . $ligne, 'Commune lycée')
            ->setCellValue('K' . $ligne, 'Académie')
            ->setCellValue('L' . $ligne, 'Equipes')
            ->setCellValue('M' . $ligne, 'Contact');;
        $ligne += 1;

        foreach ($listProfs as $prof) {


            $sheet->setCellValue('A' . $ligne, $prof->getUser()->getNom())
                ->setCellValue('B' . $ligne, $prof->getUser()->getPrenom())
                ->setCellValue('C' . $ligne, $prof->getUser()->getAdresse())
                ->setCellValue('D' . $ligne, $prof->getUser()->getVille())
                ->setCellValue('E' . $ligne, $prof->getUser()->getCode())
                ->setCellValue('F' . $ligne, $prof->getUser()->getEmail())
                ->getCell('G' . $ligne)->setValueExplicit($prof->getUser()->getPhone(), \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING);
            if ($prof->getUser()->getUaiId() !== null) {
                $sheet->setCellValue('H' . $ligne, $prof->getUser()->getUaiId()->getUai())
                    ->setCellValue('I' . $ligne, $prof->getUser()->getUaiId()->getNom())
                    ->setCellValue('J' . $ligne, $prof->getUser()->getUaiId()->getCommune())
                    ->setCellValue('K' . $ligne, $prof->getUser()->getUaiId()->getAcademie())
                    ->setCellValue('L' . $ligne, $prof->getEquipesstring())
                    ->setCellValue('M' . $ligne, $prof->getUser()->getContact());
            }

            //$equipesstring = explode('-', $prof->getEquipesstring());

            $sheet->getCell('L' . $ligne)->setValueExplicit($prof->getEquipesstring());//'abc \n cde'
            $sheet->getStyle('A' . $ligne . ':M' . $ligne)->getAlignment()->setWrapText(true);

            $sheet->getRowDimension($ligne)->setRowHeight(2 * count($equipes), 'cm');
            $ligne += 1;
        }


        header('Content-Type: application/vnd.ms-excel');
        header('Content-Disposition: attachment;filename="professeurs.xls"');
        header('Cache-Control: max-age=0');

        $writer = new \PhpOffice\PhpSpreadsheet\Writer\Xls($spreadsheet);
        ob_end_clean();
        $writer->save('php://output');


    }

    #[Route("/Professeurs/editer_tableau_excel_sel,{idEdition,sel}", name: "profs_tableau_excel_sel")]
    public function editer_tableau_excel_sel(?int $idEdition = null, ?bool $sel = null)
    {
        if ($idEdition === null || $sel === null) {
            $parameters = $this->requestStack->getSession()->get('professeurs_export_selectionnes');
            $idEdition ??= (int)$parameters['idEdition'];
            $sel ??= $parameters['sel'];
        }
        $em = $this->doctrine->getManager();
        $repositoryEdition = $this->doctrine->getRepository(Edition::class);
        $repositoryEquipes = $this->doctrine->getRepository(Equipesadmin::class);
        $edition = $repositoryEdition->findOneBy(['id' => $idEdition]);
        $repositoryProfs = $this->doctrine->getManager()->getRepository(Professeurs::class);

        $queryBuilder = $repositoryProfs->createQueryBuilder('p')
            ->leftJoin('p.equipes', 'eqs')
            ->andWhere('eqs.edition =:edition')
            ->andWhere('eqs.selectionnee =:sel')
            ->andWhere('eqs.inscrite =:inscrite')
            ->setParameters(new ArrayCollection([
                new Parameter('edition', $edition),
                new Parameter('sel', intval($sel)),
                new Parameter('inscrite', 1)
            ]))
            ->leftJoin('p.user', 'u')
            ->andWhere('u.roles LIKE :role')
            ->setParameter('role', '%ROLE_PROF%')
            ->orderBy('u.nom', 'ASC');
        $listProfs = $queryBuilder->getQuery()->getResult();

        $nbEquipes = [];
        if ($listProfs != null) {//Pour regrouper les équipes sur un même professeur dans le format A/B/C
            $i = 0;
            foreach ($listProfs as $prof) {
                $equipestring = '';
                $equipesLettres = '';
                $equipes = $repositoryEquipes->createQueryBuilder('e')
                    ->where('e.edition =:edition')
                    ->setParameter('edition', $edition)
                    ->andWhere('e.idProf1 =:user OR e.idProf2 =:user')
                    ->setParameter('user', $prof->getUser())
                    ->getQuery()->getResult();
                $nbEquipes[$prof->getId()] = count($equipes);
                if ($equipes != null) {
                    foreach ($equipes as $equipe) {
                        if ($equipe->getSelectionnee() == true and $sel == '0') {//Le professeur a une équipe sélectionnée, il ne doit pas figurer dans la liste des profs non sélectionnés
                            array_splice($listProfs, $i, 1);//suppression de ce prof de la liste
                        } else {
                            if ($equipe->getIdProf1() == $prof->getUser()) {
                                $encad = '(prof1)';
                            }
                            if ($equipe->getIdProf2() == $prof->getUser()) {
                                $encad = '(encadrant2)';
                            }
                            $slugger = new AsciiSlugger();
                            $nom_equipe = $slugger->slug($equipe->getTitreProjet());
                            //$equipesLettres == '' ? $equipesLettres = $equipe->getLettre() : $equipesLettres = $equipesLettres . '/' . $equipe->getLettre();
                            if (strlen($equipe->getTitreProjet() > 40)) {

                                $nom_equipe = $equipe->getNumero() . ' : ' . $equipe->getLettre() . ':' . substr($nom_equipe, 0, 40);
                            }
                            $equipestring = $equipestring . $nom_equipe . $encad;
                            if (next($equipes) != null) {
                                $equipestring = $equipestring . "\n";
                            }

                        }

                        $prof->setEquipesstring($equipestring);
                        //$lettres[$prof->getId()] = $equipesLettres;
                        $em->persist($prof);
                        $em->flush();
                    }
                    $i++;
                }
            }
        }
        $spreadsheet = new Spreadsheet();
        $spreadsheet->getProperties()
            ->setCreator("Olymphys")
            ->setLastModifiedBy("Olymphys")
            ->setTitle("OdPF" . $edition->getEd() . "ème édition - professeurs sélectionnés")
            ->setSubject("PROFESSEURS")
            ->setDescription("Office 2007 XLSX Document pour comité")
            ->setKeywords("Office 2007 XLSX")
            ->setCategory("Test result file");

        $sheet = $spreadsheet->getActiveSheet();
        foreach (['A', 'B', 'C', 'D', 'E', 'F', 'G', 'H', 'I', 'J', 'K', 'L', 'M', 'N'] as $letter) {
            $sheet->getColumnDimension($letter)->setAutoSize(true);

        }
        $sheet->setCellValue('A1', 'Professeurs de la ' . $edition->getEd() . 'e' . ' édition');

        $ligne = 2;


        $sheet->setCellValue('A' . $ligne, 'Nom')
            ->setCellValue('B' . $ligne, 'Prénom')
            ->setCellValue('C' . $ligne, 'Adresse')
            ->setCellValue('D' . $ligne, 'Ville')
            ->setCellValue('E' . $ligne, 'Code Postal')
            ->setCellValue('F' . $ligne, 'Courriel')
            ->setCellValue('G' . $ligne, 'Contact')
            ->setCellValue('H' . $ligne, 'téléphone')
            ->setCellValue('I' . $ligne, 'Code UAI')
            ->setCellValue('J' . $ligne, 'Lycée')
            ->setCellValue('K' . $ligne, 'Commune lycée')
            ->setCellValue('L' . $ligne, 'Académie')
            ->setCellValue('M' . $ligne, 'Equipes')
            ->setCellValue('N' . $ligne, 'Lettres');
        $ligne += 1;

        foreach ($listProfs as $prof) {


            $sheet->setCellValue('A' . $ligne, $prof->getUser()->getNom())
                ->setCellValue('B' . $ligne, $prof->getUser()->getPrenom())
                ->setCellValue('C' . $ligne, $prof->getUser()->getAdresse())
                ->setCellValue('D' . $ligne, $prof->getUser()->getVille())
                ->setCellValue('E' . $ligne, $prof->getUser()->getCode())
                ->setCellValue('F' . $ligne, $prof->getUser()->getEmail())
                ->setCellValue('G' . $ligne, $prof->getUser()->getContact())
                ->getCell('H' . $ligne)->setValueExplicit($prof->getUser()->getPhone(), \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING);
            $sheet->setCellValue('I' . $ligne, $prof->getUser()->getUaiId()->getUai())
                ->setCellValue('J' . $ligne, $prof->getUser()->getUaiId()->getNom())
                ->setCellValue('K' . $ligne, $prof->getUser()->getUaiId()->getCommune());
            $sheet->setCellValue('L' . $ligne, $prof->getUser()->getUaiId()->getAcademie());

            $equipesstring = $prof->getEquipesstring();
            $sheet->getRowDimension($ligne)->setRowHeight(14 * $nbEquipes[$prof->getId()]);
            $sheet->getCell('L' . $ligne)->setValueExplicit($equipesstring, \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING);//'abc \n cde'
            //$sheet->getCell('M' . $ligne)->setValue($lettres[$prof->getId()]);

            $sheet->getStyle('A' . $ligne . ':N' . $ligne)->getAlignment()->setWrapText(true);
            $ligne += 1;
        }
        $selectionne = ' ';

        $sel == '1' ? $selectionne = 'sélectionnés' : $selectionne = 'non sélectionnés';
        $filename = 'professeurs' . '_' . $selectionne;
        header('Content-Type: application/vnd.ms-excel');
        header('Content-Disposition: attachment;filename=' . $filename . '.xls');
        header('Cache-Control: max-age=0');

        $writer = new \PhpOffice\PhpSpreadsheet\Writer\Xls($spreadsheet);
        ob_end_clean();
        $writer->save('php://output');


    }

    #[Route("/Professeurs/editer_tableau_excel_mailing,{idEdition}", name: "profs_tableau_excel_mailing")]
    public function editer_tableau_excel_mailing(?int $idEdition = null)
    {
        $idEdition ??= (int)$this->requestStack->getSession()->get('professeurs_mailing_edition');

        $em = $this->doctrine->getManager();
        $repositoryEdition = $this->doctrine->getRepository(Edition::class);
        $repositoryEquipes = $this->doctrine->getRepository(Equipesadmin::class);
        $edition = $repositoryEdition->findOneBy(['id' => $idEdition]);

        $repositoryProfs = $this->doctrine->getManager()->getRepository(Professeurs::class);

        $queryBuilder = $repositoryProfs->createQueryBuilder('p')
            ->leftJoin('p.equipes', 'eqs')
            ->andWhere('eqs.edition =:edition')
            ->setParameter('edition', $edition)
            ->leftJoin('p.user', 'u')
            ->andWhere('u.roles LIKE :role')
            ->setParameter('role', '%ROLE_PROF%')
            ->orderBy('u.nom', 'ASC');


        $listProfs = $queryBuilder->getQuery()->getResult();
        $listeEquipeProfs = [];

        if ($listProfs != null) {
            foreach ($listProfs as $prof) {
                $n = 0;

                $equipes = $repositoryEquipes->createQueryBuilder('e')
                    ->where('e.edition =:edition')
                    ->setParameter('edition', $edition)
                    ->andWhere('e.idProf1 =:user OR e.idProf2 =:user')
                    ->setParameter('user', $prof->getUser())
                    ->getQuery()->getResult();


                if ($equipes != null) {
                    foreach ($equipes as $equipe) {
                        $listeEquipeProfs[$prof->getId()][$n] = $equipe;
                        $n++;
                    }

                } else {
                    $listeEquipeProfs[$prof->getId()][$n] = null;

                }

            }
        }

        $numEs = $edition->getEd();


        $spreadsheet = new Spreadsheet();
        $spreadsheet->getProperties()
            ->setCreator("Olymphys")
            ->setLastModifiedBy("Olymphys")
            ->setTitle("OdPF" . $numEs . "ème édition - liste des professeurs et de leurs équipes")
            ->setSubject("PROFESSEURS")
            ->setDescription("Office 2007 XLSX Document pour comité")
            ->setKeywords("Office 2007 XLSX")
            ->setCategory("Test result file");

        $sheet = $spreadsheet->getActiveSheet();
        foreach (['A', 'B', 'C', 'D', 'E', 'F', 'G', 'H', 'I', 'J', 'K', 'L'] as $letter) {
            $sheet->getColumnDimension($letter)->setAutoSize(true);

        }
        $sheet->setCellValue('A1', 'Professeurs de la ' . $numEs . 'e' . ' édition');

        $ligne = 2;


        $sheet->setCellValue('A' . $ligne, 'Nom')
            ->setCellValue('B' . $ligne, 'Prénom')
            ->setCellValue('C' . $ligne, 'Courriel')
            ->setCellValue('D' . $ligne, 'Contact')
            ->setCellValue('E' . $ligne, 'Centre Cia')
            ->setCellValue('F' . $ligne, 'N° Equipe')
            ->setCellValue('G' . $ligne, 'Nom Equipe')
            ->setCellValue('H' . $ligne, 'Adresse Centre')
            ->setCellValue('I' . $ligne, 'Organisteur');


        $ligne += 1;

        foreach ($listProfs as $prof) {
            foreach ($listeEquipeProfs[$prof->getId()] as $equipe) {
                $sheet->setCellValue('A' . $ligne, $prof->getUser()->getNom())
                    ->setCellValue('B' . $ligne, $prof->getUser()->getPrenom())
                    ->setCellValue('C' . $ligne, $prof->getUser()->getEmail())
                    ->setCellValue('D' . $ligne, $prof->getUser()->getContact());
                if ($equipe != null) {
                    if ($equipe->getCentre() != null) {
                        $sheet->setCellValue('E' . $ligne, $equipe->getCentre()->getCentre())
                            ->setCellValue('H' . $ligne, $equipe->getCentre()->getLieu())
                            ->setCellValue('I' . $ligne, $equipe->getCentre()->getOrganisateur());;
                    }
                    $sheet->setCellValue('F' . $ligne, $equipe->getNumero())
                        ->setCellValue('G' . $ligne, $equipe->getTitreProjet());
                }
                $ligne += 1;
            }
        }


        header('Content-Type: application/vnd.ms-excel');
        header('Content-Disposition: attachment;filename="professeurs_mailing.xls"');
        header('Cache-Control: max-age=0');

        $writer = new \PhpOffice\PhpSpreadsheet\Writer\Xls($spreadsheet);
        ob_end_clean();
        $writer->save('php://output');


    }

    #[Route("/Professeurs/editer_tableau_excel_mailing_tous", name: "profs_tableau_excel_mailing_tous")]
    public function editer_tableau_excel_mailing_Tous()
    {


        $em = $this->doctrine->getManager();
        $repositoryEdition = $this->doctrine->getRepository(Edition::class);
        $repositoryProfs = $this->doctrine->getManager()->getRepository(Professeurs::class);

        $queryBuilder = $repositoryProfs->createQueryBuilder('p')
            ->leftJoin('p.equipes', 'eqs')
            ->leftJoin('p.user', 'u')
            ->andWhere('u.roles LIKE :role')
            ->setParameter('role', '%ROLE_PROF%')
            ->andWhere('u.autorisationListeDiffusion = true')
            ->orderBY('u.nom', 'ASC');


        $listProfs = $queryBuilder->getQuery()->getResult();
        $listeEquipeProfs = [];

        $spreadsheet = new Spreadsheet();
        $spreadsheet->getProperties()
            ->setCreator("Olymphys")
            ->setLastModifiedBy("Olymphys")
            ->setTitle("OdPF" . " liste des professeurs")
            ->setSubject("PROFESSEURS")
            ->setDescription("Office 2007 XLSX Document pour comité")
            ->setKeywords("Office 2007 XLSX")
            ->setCategory("Test result file");

        $sheet = $spreadsheet->getActiveSheet();
        foreach (['A', 'B', 'C', 'D', 'E', 'F', 'G', 'H', 'I', 'J', 'K', 'L'] as $letter) {
            $sheet->getColumnDimension($letter)->setAutoSize(true);

        }
        $sheet->setCellValue('A1', 'Professeurs');

        $ligne = 2;


        $sheet->setCellValue('A' . $ligne, 'Nom')
            ->setCellValue('B' . $ligne, 'Prénom')
            ->setCellValue('C' . $ligne, 'Courriel')
            ->setCellValue('D' . $ligne, 'Contact');


        $ligne += 1;

        foreach ($listProfs as $prof) {
            try {
                if ($prof->getUser() != null) {
                    $sheet->setCellValue('A' . $ligne, $prof->getUser()->getNom())
                        ->setCellValue('B' . $ligne, $prof->getUser()->getPrenom())
                        ->setCellValue('C' . $ligne, $prof->getUser()->getEmail())
                        ->setCellValue('D' . $ligne, $prof->getUser()->getContact());

                    $ligne += 1;
                }
            } catch (\Exception $exception) {

            }

        }


        header('Content-Type: application/vnd.ms-excel');
        header('Content-Disposition: attachment;filename="professeurs_mailing.xls"');
        header('Cache-Control: max-age=0');

        $writer = new \PhpOffice\PhpSpreadsheet\Writer\Xls($spreadsheet);
        ob_end_clean();
        $writer->save('php://output');


    }

}
