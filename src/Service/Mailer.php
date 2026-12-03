<?php

namespace App\Service;

use App\Entity\Equipesadmin;
use App\Entity\Uai;
use App\Entity\User;
use App\Repository\ElevesinterRepository;
use Symfony\Bridge\Twig\Mime\TemplatedEmail;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mime\Address;
use Symfony\Component\Mime\Email;
use Symfony\Component\Security\Core\User\UserInterface;
use Symfony\Component\Security\Http\Authentication\UserAuthenticatorInterface;
use Twig\Environment;

class Mailer
{
    private RequestStack $requestStack;
    private MailerInterface $mailer;
    private ElevesinterRepository $elevesinterRepository;
    private $twig;

    public function __construct(
        MailerInterface       $mailer,
        Environment           $twig,
        RequestStack          $requestStack,
        ElevesinterRepository $elevesinterRepository
    )
    {

        $this->mailer = $mailer;
        $this->twig = $twig;
        $this->requestStack = $requestStack;
        $this->elevesinterRepository = $elevesinterRepository;
    }

    /**
     * @throws TransportExceptionInterface
     */
    public function sendMessage(User $user, Uai $rne_obj): TemplatedEmail
    {
        $email = (new TemplatedEmail())
            ->from(new Address('info@olymphys.fr'))
            ->to('info@olymphys.fr')
            ->subject('Inscription d\'un nouvel utilisateur')
            ->htmlTemplate('email/nouvel_utilisateur.html.twig')
            ->context([
                'user' => $user,
                'uai' => $rne_obj
            ]);
        $this->mailer->send($email);
        return $email;
    }


    /**
     * @throws TransportExceptionInterface
     */
    public function SendVerifEmail(User $user): TemplatedEmail
    {
        $email = (new TemplatedEmail())
            ->from('info@olymphys.fr')
            ->to($user->getEmail());
        if ($user->getContact()) {
            $email->addCc($user->getContact());
        }
        //new Address($user->getEmail())
        $email->subject('Olymphys-Confirmation de votre inscription')

            // path of the Twig template to render
            ->htmlTemplate('email/bienvenue.html.twig')

            // pass variables (name => value) to the template
            ->context([
                'expiration_date' => new \DateTime('+24 hours'),
                'user' => $user
            ]);
        $this->mailer->send($email);
        return $email;
    }


    /**
     * @throws TransportExceptionInterface
     */
    public function sendConfirmFile(Equipesadmin $equipe, $type_fichier, $user, $fichier): Email
    {
        $email = (new TemplatedEmail())
            ->from('info@olymphys.fr')
            //->to('webmestre2@olymphys.fr')
            ->addCc('webmestre3@olymphys.fr')
            ->addCc('webmestre4@olymphys.fr')
            ->addCc($user->getEmail());//'webmestre2@olymphys.fr', 'Denis'*/
        if ($user->getContact()) {
            $email->addCc($user->getContact());
        }
        if ($type_fichier === 'fiche securité(présentation)' or $type_fichier === 'fiche securité(exposition)') {

            $email->addCc('lahmidani.fouad@free.fr', 'pascale.rv@gmail.com', 'claire.chalnot@gmail.com')
                ->attachFromPath('odpf/odpf-archives/' . $this->requestStack->getSession()->get('edition')->getEd() . '/fichiers/fichessecur/' . $fichier->getFichier());

        }
        $equipe->getSelectionnee() != true ? $infoequipe = $equipe->getInfoequipe() : $infoequipe = $equipe->getInfoequipenat();
        $email->htmlTemplate('email/confirm_fichier.html.twig')
            ->subject('Depot du fichier ' . $type_fichier . ' de l\'équipe ' . $infoequipe)
            //->text('L\'equipe ' . $equipe->getInfoequipe() . ' a déposé un fichier : ' . $type_fichier)
            ->context(['equipe' => $equipe, 'typeFichier' => $type_fichier, 'userNom' => $user->getPrenomNom(), 'user_email' => $user->getEmail()]);

        $this->mailer->send($email);

        return $email;

    }


    /**
     * @throws TransportExceptionInterface
     */
    public function sendFrais($fichier, $user): TemplatedEmail
    {
        $email = (new TemplatedEmail())
            ->from('info@olymphys.fr')
            ->to(new Address($user->getEmail(), $user->getNom()))
            // ->from($user->getEmail())
            ->subject('Envoi de frais')
            ->htmlTemplate('email/envoi_des_frais.html.twig')
            ->attach(fopen($fichier, 'r'))
            ->context([
                'user' => $user,
            ]);

        $this->mailer->send($email);
        return $email;
    }

    /**
     * @throws TransportExceptionInterface
     */
    public function adminConfirmeInscriptionEquipeHorsAdage(Equipesadmin $equipe, $prof1, ?User $prof2 = null): Email
    {
        $email = (new TemplatedEmail())
            ->from('info@olymphys.fr')
            //->addCc('webmestre2@olymphys.fr') //'webmestre2@olymphys.fr', 'Denis'
            ->addTo($prof1->getEmail())
            ->addCc('webmestre3@olymphys.fr')
            ->addCc('webmestre4@olymphys.fr')
            ->addCc('emma.gosse@orange.fr')
            ->htmlTemplate('email/confirme_inscription_hors_adage.html.twig')
            ->subject('Inscription de l\'équipe  ' . $equipe->getNumero() . ' par ' . $prof1->getPrenomNom())
            ->context(['equipe' => $equipe, 'userNom' => $prof1->getPrenomNom(), 'userMail' => $prof1->getEmail()]);//la valeur de la variable user ne passe pas dans le template, sécurité ? D'où les strings Nom et images
        if ($prof1->getContact() !== null) {
            $email->addCc($prof1->getContact());
        }
        if ($prof2 !== null) {
            $email->addTo($prof2->getEmail());
            if ($prof2->getContact() !== null) {
                $email->addCc($prof2->getContact());
            }
        }
        $this->mailer->send($email);

        return $email;
    }


    /**
     * @throws TransportExceptionInterface
     */
    public function sendConfirmeInscriptionEquipe(Equipesadmin $equipe, $user, $modif, $checkChange, ?User $prof2 = null): Email
    {

        if (!$modif) {
            $hasStudents = $this->elevesinterRepository->findOneBy(['equipe' => $equipe]) !== null;
            $email = (new TemplatedEmail())
                ->from('info@olymphys.fr')
                //->addCc('webmestre2@olymphys.fr') //'webmestre2@olymphys.fr', 'Denis'
                ->addTo($user->getEmail())
                ->addCc('webmestre3@olymphys.fr')
                ->addCc('webmestre4@olymphys.fr')
                ->addCc('emma.gosse@orange.fr')
                ->htmlTemplate('email/confirme_inscription.html.twig')
                ->subject('Inscription de l\'équipe  ' . $equipe->getNumero() . ' par ' . $user->getPrenomNom())
                ->context([
                    'equipe' => $equipe,
                    'userNom' => $user->getPrenomNom(),
                    'userMail' => $user->getEmail(),
                    'hasStudents' => $hasStudents,
                ]);//la valeur de la variable user ne passe pas dans le template, sécurité ? D'où les strings Nom et images

            $this->mailer->send($email);
            /* ->attachFromPath('docequipes/30-fiche matériel-sécurité.doc');
         ->html('Bonjour<br>
                     Nous confirmons que ' . $equipe->getIdProf1()->getPrenomNom() . '(<a href="' . $user->getEmail() . '">' . $user->getEmail() .
             '</a>) du lycée ' . $equipe->getNomLycee() . ' de ' . $equipe->getLyceeLocalite() . ' a inscrit une nouvelle équipe denommée : ' . $equipe->getTitreProjet() .
             '<br>Veuillez prendre connaissance de la fiche sécurité disponible dans votre espace pour vérifier que les expériences de votre projet sont conformes aux exigences de sécurité imposées dans un établissement scolaire
              <br>Le comité national des Olympiades de Physique');
         */
        }
        if ($modif) {
            $changetext = '';
            if ($checkChange != null) {
                if (isset($checkChange['inscrite'])) {
                    if ($checkChange['inscrite'] == 'NON') {
                        $changetext = '<h1>Désinscription de l\'équipe !</h1><br>';
                        $checkChange['inscrite'] = $equipe->getIdProf1()->getPrenomNom() . '(<a href="' . $user->getEmail() . '">' . $user->getEmail() .
                            '</a>) du lycée ' . $equipe->getNomLycee() . ' de ' . $equipe->getLyceeLocalite() . ' a désinscrit l\'équipe ' . $equipe->getNumero() . ' denommée : ' . $equipe->getTitreProjet();
                    }
                    if ($checkChange['inscrite'] == 'OUI') {
                        $changetext = '<h1>Réinscription de l\'équipe !</h1><br>';
                        $checkChange['inscrite'] = $equipe->getIdProf1()->getPrenomNom() . '(<a href="' . $user->getEmail() . '">' . $user->getEmail() .
                            '</a>) du lycée ' . $equipe->getNomLycee() . ' de ' . $equipe->getLyceeLocalite() . ' a réinscrit l\'équipe ' . $equipe->getNumero() . ' denommée : ' . $equipe->getTitreProjet();

                    }

                }
                foreach ($checkChange as $change) {

                    $changetext .= ' - ' . $change . '<br>';

                }
            }

            $email = (new Email())
                ->from('info@olymphys.fr')
                //->to('webmestre2@olymphys.fr') //'webmestre2@olymphys.fr', 'Denis'
                ->cc('webmestre3@olymphys.fr')
                ->addCc('webmestre4@olymphys.fr')
                ->addCc('emma.gosse@orange.fr')
                ->subject('Modification de l\'équipe ' . $equipe->getTitreProjet() . ' par ' . $user->getPrenomNom())
                ->html('Bonjour<br>' .
                    $user->getPrenomNom() . '( <a href="' . $user->getEmail() . '">' . $user->getEmail() .
                    '</a>)  du lycée ' . $equipe->getNomLycee() . ' de ' . $equipe->getLyceeLocalite() . ' a modifié l\'équipe  n° ' . $equipe->getNumero() . ' : ' . $equipe->getTitreProjet()
                    . '<br> Modifications apportées :<br>' . $changetext . '<br> <br>Le comité national des Olympiades de Physique France');

            $this->mailer->send($email);
        }
        return $email;

    }

    /**
     * @throws TransportExceptionInterface
     */
    public function sendConfirmeAdminInscriptionEquipe(Equipesadmin $equipe, $user, ?User $prof2 = null): Email
    {


        $email = (new TemplatedEmail())
            ->from('info@olymphys.fr')
            //->addCc('webmestre2@olymphys.fr') //'webmestre2@olymphys.fr', 'Denis'
            ->addTo($user->getEmail())
            ->addCc('webmestre3@olymphys.fr')
            ->addCc('webmestre4@olymphys.fr')
            ->addCc('emma.gosse@orange.fr')
            ->htmlTemplate('email/confirme_admin_inscription.html.twig')
            ->subject('Inscription de l\'équipe  ' . $equipe->getNumero() . ' par ' . $user->getPrenomNom())
            ->context(['equipe' => $equipe, 'userNom' => $user->getPrenomNom(), 'userMail' => $user->getEmail()]);//la valeur de la variable user ne passe pas dans le template, sécurité ? D'où les strings Nom et images
        if ($prof2 !== null && $prof2->getEmail() !== null && $prof2->getEmail() !== ''
            && $prof2->getEmail() !== $user->getEmail()) {
            $email->addTo($prof2->getEmail());
        }
        /* ->attachFromPath('docequipes/30-fiche matériel-sécurité.doc');
     ->html('Bonjour<br>
                 Nous confirmons que ' . $equipe->getIdProf1()->getPrenomNom() . '(<a href="' . $user->getEmail() . '">' . $user->getEmail() .
         '</a>) du lycée ' . $equipe->getNomLycee() . ' de ' . $equipe->getLyceeLocalite() . ' a inscrit une nouvelle équipe denommée : ' . $equipe->getTitreProjet() .
         '<br>Veuillez prendre connaissance de la fiche sécurité disponible dans votre espace pour vérifier que les expériences de votre projet sont conformes aux exigences de sécurité imposées dans un établissement scolaire
          <br>Le comité national des Olympiades de Physique');
     */


        $this->mailer->send($email);

        return $email;

    }

    /**
     * @throws TransportExceptionInterface
     */
    public function sendInscriptionUserJure($orgacia, $jure, $pwd, $centre): TemplatedEmail//Le juré cia créé pat orgacia est ainsi prévenu de l'ouverture de son compte olymphys
    {
        $email = (new TemplatedEmail())
            ->from('info@olymphys.fr')
            ->to($jure->getEmail())//Pour prévenir le juré de son inscription
            ->addCc('info@olymphys.fr')//prévient olymphys
            ->addCc($orgacia->getEmail())// prévient l'oganisateur cia
            ->htmlTemplate('email/confirme_user_jure.html.twig')
            ->subject('Votre compte Olymphys a été créé')
            ->context(['centrecia' => $centre, 'jureNom' => $jure->getprenomNom(), 'jureLogin' => $jure->getEmail(), 'mailJure' => $jure->getEmail(), 'pwd' => $pwd, 'courriel' => $jure->getEmail(), 'orgacia' => $orgacia->getPrenom().' '.$orgacia->getNom()]);

        $this->mailer->send($email);
        return $email;
    }

    /**
     * @throws TransportExceptionInterface
     */
    public function sendInscriptionJureCia($orgacia, $jure, $pwd, $centre): TemplatedEmail
    {
        $email = (new TemplatedEmail())
            ->from('info@olymphys.fr')
            ->to($jure->getEmail())//Pour prévenir le juré de son inscription en tant que juré du centrecia,
            ->addCc('info@olymphys.fr')//prévient olymphys
            ->addCc($orgacia->getEmail())// prévient l'oganisateur cia
            ->htmlTemplate('email/confirme_jure_cia.html.twig')
            ->subject('OdPF-Votre compte juré du centre de ' . $jure->getCentrecia())
            ->context(['centrecia' => $centre, 'jureNom' => $jure->getPrenomJure() . ' ' . $jure->getNomJure(), 'orgacia' => $orgacia->getEmail()]);

        $this->mailer->send($email);
        return $email;

    }

    /**
     * @throws TransportExceptionInterface
     */
    public function sendInscriptionJure($jure, $pwd): TemplatedEmail
    {
        $email = (new TemplatedEmail())
            ->from('info@olymphys.fr')
            ->to($jure->getEmail())//Pour prévenir le juré de son inscription en tant que juré,
            ->addCc('info@olymphys.fr')//prévient olymphys
            ->htmlTemplate('email/confirme_user_jure.html.twig')
            ->context(['jureNom' => $jure->getPrenom() . ' ' . $jure->getNom(),
                'mailJure' => $jure->getEmail(),
                'pwd' => $pwd])
            ->subject('OdPF-Votre compte juré du concours national ');


        $this->mailer->send($email);
        return $email;

    }

    /**
     * @throws TransportExceptionInterface
     */
    public function sendCreationCompteProf($prof, $nomPrenomProf, $pwd): TemplatedEmail//utilisé lors de l'import des données adage
    {
        $email = (new TemplatedEmail())
            ->from('info@olymphys.fr')
            ->to($prof->getEmail())//Pour prévenir le prof de son inscription,
            ->addCc('info@olymphys.fr')//prévient olymphys pour vérification
            ->htmlTemplate('email/confirme_user_prof.html.twig')
            ->context(['NomPrenomProf' => $nomPrenomProf,
                'mailProf' => $prof->getEmail(),
                'pwd' => $pwd])
            ->subject('OdPF-Votre compte professeur du site Olymphys ');
        if ($prof->getContact() !== null) {
            $email->cc($prof->getContact());
        }

        $this->mailer->send($email);
        return $email;

    }

    /**
     * @throws TransportExceptionInterface
     */
    public function sendConseil($conseil, $prof1, User $prof2 = null): TemplatedEmail
    {
        $email = (new TemplatedEmail())
            ->from(new Address('info@olymphys.fr'))
            ->to($prof1->getEmail());
        if ($prof2 !== null) {
            $email->cc($prof2->getEmail());
            if ($prof2->getContact() !== null) {
                $email->cc($prof2->getContact());
            }
        }
        $email->subject('Conseils du jury Cia à votre équipe')
            ->htmlTemplate('email/conseilCia.html.twig')
            ->context([
                'conseil' => $conseil->getTexte(),
                'equipe' => $conseil->getEquipe()

            ]);
        if ($prof1->getContact() !== null) {
            $email->cc($prof1->getContact());
        }
        $this->mailer->send($email);
        return $email;
    }

    public function sendConseilCn($conseil, $prof1, User $prof2 = null): TemplatedEmail
    {
        $email = (new TemplatedEmail())
            ->from(new Address('info@olymphys.fr'))
            ->to($prof1->getEmail());
        if ($prof2 !== null) {
            $email->cc($prof2->getEmail());
            if ($prof2->getContact() !== null) {
                $email->cc($prof2->getContact());
            }
        }
        $email->subject($conseil->getEquipe()->getEquipeinter()->getEdition()->getEd() . 'e-OdPF-Conseils du jury du concours national  à votre équipe')
            ->htmlTemplate('email/conseilCn.html.twig')
            ->context([
                'conseil' => $conseil->getTexte(),
                'equipe' => $conseil->getEquipe()->getEquipeinter()

            ]);
        if ($prof1->getContact() !== null) {
            $email->cc($prof1->getContact());
        }
        $this->mailer->send($email);
        return $email;
    }

    /**
     * @throws TransportExceptionInterface
     */
    public function sendVerifieMailEleve($eleve): TemplatedEmail
    {
        $email = (new TemplatedEmail())
            ->from(new Address('info@olymphys.fr'))
            ->to($eleve->getCourriel());

        $email->subject('Vérification de votre adresse de messagerie')
            ->htmlTemplate('email/verifieMail.html.twig')
            ->context([
                'eleve' => $eleve,

            ]);
        $this->mailer->send($email);
        return $email;
    }

    public function sendAvertissementMail($user, $eleves)
    {
        $email = (new TemplatedEmail())
            ->from(new Address('info@olymphys.fr'))
            ->to($user->getEmail());

        $email->subject('Vérification des adresses de messagerie de vos élèves')
            ->htmlTemplate('email/avertissementMail.html.twig')
            ->context([
                'eleves' => $eleves,

            ]);
        $this->mailer->send($email);
        return $email;

    }

    public function sendIntivationCn($quidam, $fichier, $flyer, $politesse)
    {

        $edition = $this->requestStack->getSession()->get('edition');
        $lieu = $edition->getLieu();
        $structure = explode(',', $lieu)[0];
        $adress = explode(',', $lieu)[1];
        $email = (new TemplatedEmail())
            ->from('info@olymphys.fr')
            ->to($quidam[2])
            ->attachFromPath($fichier)
            ->attachFromPath($flyer)
            ->htmlTemplate('email/envoi_invitation.html.twig')
            ->subject('OdPF-Votre invitation pour le concours national')
            ->context(['quidam' => $quidam, 'politesse' => $politesse, 'edition' => $edition->getEd(), 'structure' => $structure, 'adress' => $adress]);

        $this->mailer->send($email);

        return $email;
    }

}