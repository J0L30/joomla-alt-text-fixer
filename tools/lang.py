# Builds the en-GB / fr-FR / ar-AA language files from one table, so the three stay in sync.
import os
ROOT = os.path.join(os.path.dirname(__file__), '..', 'src')
HEAD = '; Lycorax Alt Text Fixer\n; (C) 2026 Youssef Ferri, Lycorax Technologies\n; License GNU General Public License version 2 or later; see LICENSE.txt\n; Note: All ini files need to be saved as UTF-8\n\n'

COM = {
 'COM_LYCORAXALT': ('Alt Text Fixer','Alt Text Fixer','Alt Text Fixer'),
 'COM_LYCORAXALT_OPTIONS_LABEL': ('Alt text','Texte alternatif','النص البديل'),
 'COM_LYCORAXALT_OPT_LANGUAGE': ('Suggestion language','Langue des suggestions','لغة الاقتراحات'),
 'COM_LYCORAXALT_OPT_LANGUAGE_DESC': ('Automatic: the site language, the language set on each article or module, and Arabic words for titles written in Arabic script. Mixed: each image follows the language of its own article or module title. Or one language everywhere.',
   "Automatique : la langue du site, la langue réglée sur chaque article ou module, et des mots arabes pour les titres écrits en arabe. Mixte : chaque image suit la langue du titre de son article ou module. Ou une seule langue partout.",
   'تلقائي: لغة الموقع، واللغة المحددة لكل مقال أو وحدة، وكلمات عربية للعناوين المكتوبة بالحروف العربية. مختلط: كل صورة تتبع لغة عنوان مقالها أو وحدتها. أو لغة واحدة في كل مكان.'),
 'COM_LYCORAXALT_LANG_AUTO': ('Automatic','Automatique','تلقائي'),
 'COM_LYCORAXALT_LANG_MIXED': ('Mixed: each image follows its title (EN/FR/AR)','Mixte : chaque image suit son titre (EN/FR/AR)','مختلط: كل صورة تتبع عنوانها (EN/FR/AR)'),
 'COM_LYCORAXALT_LANG_EN': ('English','Anglais','الإنجليزية'),
 'COM_LYCORAXALT_LANG_FR': ('French','Français','الفرنسية'),
 'COM_LYCORAXALT_LANG_AR': ('Arabic','Arabe','العربية'),
 'COM_LYCORAXALT_OPT_SEO': ('SEO extras','Extras SEO','إضافات SEO'),
 'COM_LYCORAXALT_OPT_SEO_DESC': ('Serves /llms.txt and /lycoraxalt-image-sitemap.xml from your published public articles. Off: both stop at once.',
   "Sert /llms.txt et /lycoraxalt-image-sitemap.xml à partir de vos articles publics publiés. Désactivé : les deux s'arrêtent tout de suite.",
   'يقدّم /llms.txt و/lycoraxalt-image-sitemap.xml من مقالاتك العامة المنشورة. عند الإيقاف: يتوقف الاثنان فورًا.'),
 'COM_LYCORAXALT_OPT_BATCH': ('Batch size','Taille des lots','حجم الدفعة'),
 'COM_LYCORAXALT_OPT_BATCH_DESC': ('Articles or modules handled per request. Lower it if your host times out.',
   "Articles ou modules traités par requête. Baissez-la si votre hébergeur coupe les requêtes trop longues.",
   'عدد المقالات أو الوحدات في كل طلب. قلّله إذا كانت الاستضافة تقطع الطلبات الطويلة.'),
 'COM_LYCORAXALT_SIMPLE_TITLE': ('Fix your image alt text in three steps','Corrigez le texte alternatif de vos images en trois étapes','أصلح النص البديل لصورك في ثلاث خطوات'),
 'COM_LYCORAXALT_START_WITH_SCAN': ('Start with a scan. Nothing is changed until you press Fix all.',"Commencez par une analyse. Rien n'est modifié avant que vous cliquiez sur Tout corriger.",'ابدأ بالفحص. لا يتغير شيء حتى تضغط على إصلاح الكل.'),
 'COM_LYCORAXALT_SCORE': ('Score: %s/100. %s of %s images have good alt text.','Score : %s/100. %s images sur %s ont un bon texte alternatif.','النتيجة: %s/100. %s من أصل %s صورة لها نص بديل جيد.'),
 'COM_LYCORAXALT_SCAN': ('Scan','Analyser','فحص'),
 'COM_LYCORAXALT_SCAN_DESC': ('Checks every image in articles and Custom modules: missing, weak or copied alt text, and camera file names like IMG_1234.',
   "Vérifie chaque image des articles et des modules Personnalisé : texte alternatif manquant, faible ou copié, et noms de fichiers d'appareil photo comme IMG_1234.",
   'يفحص كل صورة في المقالات والوحدات المخصصة: نص بديل مفقود أو ضعيف أو منسوخ، وأسماء ملفات الكاميرا مثل IMG_1234.'),
 'COM_LYCORAXALT_FIX_ALL': ('Fix all','Tout corriger','إصلاح الكل'),
 'COM_LYCORAXALT_FIX_ALL_DESC': ('Writes %s suggestions at once, only where the alt is missing, empty or a file name. Images with no honest suggestion are left as they are.',
   "Écrit %s suggestions d'un coup, seulement là où le texte alternatif manque, est vide ou est un nom de fichier. Les images sans suggestion honnête restent telles quelles.",
   'يكتب %s اقتراحًا دفعة واحدة، فقط حيث يكون النص البديل مفقودًا أو فارغًا أو اسم ملف. الصور التي لا يوجد لها اقتراح صادق تبقى كما هي.'),
 'COM_LYCORAXALT_AFTER_SCAN': ('Available after a scan.','Disponible après une analyse.','متاح بعد الفحص.'),
 'COM_LYCORAXALT_UNDO': ('Undo','Annuler','تراجع'),
 'COM_LYCORAXALT_UNDO_DESC': ('Puts back the alt text each image had before this extension first changed it (%s images).',
   "Remet le texte alternatif que chaque image avait avant la première modification par cette extension (%s images).",
   'يعيد النص البديل الذي كان لكل صورة قبل أن تغيّره هذه الإضافة أول مرة (%s صورة).'),
 'COM_LYCORAXALT_LAST_SCAN': ('Last scan: %s','Dernière analyse : %s','آخر فحص: %s'),
 'COM_LYCORAXALT_FOUND': ('What the scan found','Ce que l\'analyse a trouvé','ما وجده الفحص'),
 'COM_LYCORAXALT_FILE_HINT': ('(file name hint: files are never renamed)','(indice sur le nom de fichier : les fichiers ne sont jamais renommés)','(تلميح عن اسم الملف: لا تتم إعادة تسمية الملفات أبدًا)'),
 'COM_LYCORAXALT_PREVIEW_TITLE': ('Preview of Fix all (dry run)','Aperçu de Tout corriger (simulation)','معاينة إصلاح الكل (تجربة دون تغيير)'),
 'COM_LYCORAXALT_PREVIEW_DESC': ('%s images have a suggestion ready. Nothing is changed until you press Fix all, and every change can be undone. The first 200 are shown.',
   "%s images ont une suggestion prête. Rien n'est modifié avant que vous cliquiez sur Tout corriger, et chaque modification peut être annulée. Les 200 premières sont affichées.",
   '%s صورة لها اقتراح جاهز. لا يتغير شيء حتى تضغط على إصلاح الكل، ويمكن التراجع عن كل تغيير. تُعرض أول 200 صورة.'),
 'COM_LYCORAXALT_MANUAL_TITLE': ('To review by hand','À revoir à la main','للمراجعة يدويًا'),
 'COM_LYCORAXALT_MANUAL_DESC': ('Fix all does not change these: the alt exists but could be better, there is no honest context to suggest from, or the image is marked as decorative. Open the article or module to edit them. The first 100 are shown.',
   "Tout corriger ne modifie pas celles-ci : le texte alternatif existe mais pourrait être meilleur, il n'y a pas de contexte honnête pour proposer un texte, ou l'image est marquée comme décorative. Ouvrez l'article ou le module pour les modifier. Les 100 premières sont affichées.",
   'لا يغيّر إصلاح الكل هذه الصور: النص البديل موجود لكن يمكن تحسينه، أو لا يوجد سياق صادق للاقتراح منه، أو الصورة معلّمة كزخرفية. افتح المقال أو الوحدة لتعديلها. تُعرض أول 100 صورة.'),
 'COM_LYCORAXALT_COL_WHERE': ('Where','Où','المكان'),
 'COM_LYCORAXALT_COL_IMAGE': ('Image','Image','الصورة'),
 'COM_LYCORAXALT_COL_NOW': ('Alt now','Texte actuel','النص الحالي'),
 'COM_LYCORAXALT_COL_AFTER': ('Alt after Fix all','Texte après correction','النص بعد الإصلاح'),
 'COM_LYCORAXALT_COL_CONFIDENCE': ('Confidence','Confiance','الثقة'),
 'COM_LYCORAXALT_COL_PROBLEMS': ('Problems','Problèmes','المشاكل'),
 'COM_LYCORAXALT_NO_ALT': ('(no alt)','(aucun texte)','(بدون نص بديل)'),
 'COM_LYCORAXALT_FIELD_INTROTEXT': ('Article text (intro)','Texte de l\'article (introduction)','نص المقال (المقدمة)'),
 'COM_LYCORAXALT_FIELD_FULLTEXT': ('Article text (full)','Texte de l\'article (suite)','نص المقال (التتمة)'),
 'COM_LYCORAXALT_FIELD_IMAGE_INTRO': ('Intro image','Image d\'introduction','صورة المقدمة'),
 'COM_LYCORAXALT_FIELD_IMAGE_FULLTEXT': ('Full article image','Image de l\'article complet','صورة المقال الكامل'),
 'COM_LYCORAXALT_FIELD_CONTENT': ('Custom module','Module Personnalisé','وحدة مخصصة'),
 'COM_LYCORAXALT_ISSUE_MISSING': ('Missing','Manquant','مفقود'),
 'COM_LYCORAXALT_ISSUE_GENERIC': ('Generic (image, photo)','Générique (image, photo)','عام (صورة، منتج)'),
 'COM_LYCORAXALT_ISSUE_FILENAME': ('Looks like a file name','Ressemble à un nom de fichier','يشبه اسم ملف'),
 'COM_LYCORAXALT_ISSUE_DUPLICATE': ('Duplicate','En double','مكرر'),
 'COM_LYCORAXALT_ISSUE_TOO_LONG': ('Longer than 125 characters','Plus de 125 caractères','أطول من 125 حرفًا'),
 'COM_LYCORAXALT_ISSUE_REDUNDANT_PREFIX': ('Starts with image of','Commence par photo de','يبدأ بـ صورة لـ'),
 'COM_LYCORAXALT_ISSUE_TITLE_ONLY': ('Only the title, repeated','Seulement le titre, répété','العنوان فقط، مكرر'),
 'COM_LYCORAXALT_ISSUE_CAMERA_FILENAME': ('Camera-style file name (IMG_, DSC_, WhatsApp, random code)','Nom de fichier d\'appareil photo (IMG_, DSC_, WhatsApp, code aléatoire)','اسم ملف بنمط الكاميرا (IMG_ أو DSC_ أو WhatsApp أو رمز عشوائي)'),
 'COM_LYCORAXALT_ISSUE_CONF_HIGH': ('High','Élevée','عالية'),
 'COM_LYCORAXALT_ISSUE_CONF_MEDIUM': ('Medium','Moyenne','متوسطة'),
 'COM_LYCORAXALT_ISSUE_CONF_REVIEW': ('Needs review','À vérifier','تحتاج مراجعة'),
 'COM_LYCORAXALT_ISSUE_CONF_MANUAL': ('Write by hand','À écrire à la main','اكتبه يدويًا'),
 'COM_LYCORAXALT_SEO_TITLE': ('SEO extras','Extras SEO','إضافات SEO'),
 'COM_LYCORAXALT_SEO_ON': ('On. When the System - Alt Text Fixer plugin is enabled, your site serves:','Activés. Quand le plugin Système - Alt Text Fixer est activé, votre site sert :','مفعّلة. عند تفعيل إضافة النظام Alt Text Fixer، يقدّم موقعك:'),
 'COM_LYCORAXALT_SEO_NOTE': ('Not served when the site is offline or the global Robots setting says noindex. On Apache with the default Joomla .htaccess, .txt and .xml paths do not reach Joomla: they work at index.php/llms.txt, or add the rewrite line from the README. Turn them off in Options.',
   "Non servis quand le site est hors ligne ou que le réglage global Robots indique noindex. Sur Apache avec le .htaccess Joomla par défaut, les chemins .txt et .xml n'arrivent pas à Joomla : ils marchent via index.php/llms.txt, ou ajoutez la ligne de réécriture du README. Désactivez-les dans Options.",
   'لا تُقدَّم عندما يكون الموقع غير متصل أو عندما يقول إعداد Robots العام noindex. على Apache مع ملف .htaccess الافتراضي لجوملا، لا تصل مسارات .txt و.xml إلى جوملا: تعمل عبر index.php/llms.txt، أو أضف سطر إعادة الكتابة من ملف README. يمكنك إيقافها من الخيارات.'),
 'COM_LYCORAXALT_SEO_OFF': ('Off. Turn them on in Options.','Désactivés. Activez-les dans Options.','متوقفة. فعّلها من الخيارات.'),
 'COM_LYCORAXALT_CREDIT': ('Made with love by Youssef Ferri, Lycorax Technologies','Made with love by Youssef Ferri, Lycorax Technologies','Made with love by Youssef Ferri, Lycorax Technologies'),
 'COM_LYCORAXALT_ERROR_BATCH': ('The batch could not finish. Nothing in it was half-written. Try again, or lower the batch size in Options.',
   "Le lot n'a pas pu se terminer. Rien n'a été écrit à moitié. Réessayez, ou baissez la taille des lots dans Options.",
   'تعذّر إكمال الدفعة. لم يُكتب شيء منها جزئيًا. حاول مرة أخرى، أو قلّل حجم الدفعة من الخيارات.'),
 'COM_LYCORAXALT_JS_SCANNING': ('Scanning… %s images checked.','Analyse… %s images vérifiées.','جارٍ الفحص… تم فحص %s صورة.'),
 'COM_LYCORAXALT_JS_SCAN_DONE': ('Scan finished: %s images.','Analyse terminée : %s images.','انتهى الفحص: %s صورة.'),
 'COM_LYCORAXALT_JS_FIXING': ('Fixing… %s images done.','Correction… %s images faites.','جارٍ الإصلاح… تم %s صورة.'),
 'COM_LYCORAXALT_JS_FIX_DONE': ('Done: %s images fixed, %s skipped (changed since the scan, open in an editor, or not yours to edit).',
   "Terminé : %s images corrigées, %s ignorées (modifiées depuis l'analyse, ouvertes dans un éditeur, ou sans droit de modification).",
   'تم: إصلاح %s صورة، وتخطي %s (تغيّرت منذ الفحص، أو مفتوحة في محرر، أو لا تملك صلاحية تعديلها).'),
 'COM_LYCORAXALT_JS_UNDOING': ('Undoing… %s images restored.','Annulation… %s images restaurées.','جارٍ التراجع… تمت استعادة %s صورة.'),
 'COM_LYCORAXALT_JS_UNDO_DONE': ('Done: %s images restored, %s could not be restored.','Terminé : %s images restaurées, %s non restaurées.','تم: استعادة %s صورة، وتعذّرت استعادة %s.'),
 'COM_LYCORAXALT_JS_CONFIRM_FIX': ('Write the alt text for %s images? You can undo it later.','Écrire le texte alternatif de %s images ? Vous pourrez annuler ensuite.','كتابة النص البديل لـ %s صورة؟ يمكنك التراجع لاحقًا.'),
 'COM_LYCORAXALT_JS_CONFIRM_UNDO': ('Put back the original alt text of %s images?','Remettre le texte alternatif d\'origine de %s images ?','إعادة النص البديل الأصلي لـ %s صورة؟'),
}
COM_SYS = {
 'COM_LYCORAXALT': COM['COM_LYCORAXALT'],
 'COM_LYCORAXALT_MENU': ('Alt Text Fixer','Alt Text Fixer','Alt Text Fixer'),
 'COM_LYCORAXALT_XML_DESCRIPTION': ('Scan, fix all and undo image alt text in articles and Custom modules, with English, French and Arabic suggestions. Fully local: no AI keys, no external requests.',
   "Analysez, corrigez tout et annulez le texte alternatif des images dans les articles et les modules Personnalisé, avec des suggestions en anglais, français et arabe. Entièrement local : aucune clé IA, aucune requête externe.",
   'افحص وأصلح الكل وتراجع عن النص البديل للصور في المقالات والوحدات المخصصة، مع اقتراحات بالإنجليزية والفرنسية والعربية. محلي بالكامل: بلا مفاتيح ذكاء اصطناعي ولا طلبات خارجية.'),
}
PLG = {
 'PLG_SYSTEM_LYCORAXALT': ('System - Alt Text Fixer','Système - Alt Text Fixer','النظام - Alt Text Fixer'),
 'PLG_SYSTEM_LYCORAXALT_XML_DESCRIPTION': ('Serves /llms.txt and an image sitemap for Alt Text Fixer when its SEO extras switch is on. No outgoing requests.',
   "Sert /llms.txt et un sitemap d'images pour Alt Text Fixer quand son interrupteur Extras SEO est activé. Aucune requête sortante.",
   'يقدّم /llms.txt وخريطة موقع للصور لإضافة Alt Text Fixer عند تفعيل مفتاح إضافات SEO. بلا طلبات صادرة.'),
}
PKG = {
 'PKG_LYCORAXALT': ('Alt Text Fixer Package','Paquet Alt Text Fixer','حزمة Alt Text Fixer'),
 'PKG_LYCORAXALT_XML_DESCRIPTION': COM_SYS['COM_LYCORAXALT_XML_DESCRIPTION'],
}
TAGS = ['en-GB','fr-FR','ar-AA']
def esc(v):
    return v.replace('"', '\\"')
def write(path, table, i):
    os.makedirs(os.path.dirname(path), exist_ok=True)
    with open(path, 'w', encoding='utf-8') as f:
        f.write(HEAD)
        for k, v in table.items():
            f.write('%s="%s"\n' % (k, esc(v[i])))
for i, tag in enumerate(TAGS):
    write(f'{ROOT}/com_lycoraxalt/admin/language/{tag}/com_lycoraxalt.ini', COM, i)
    write(f'{ROOT}/com_lycoraxalt/admin/language/{tag}/com_lycoraxalt.sys.ini', COM_SYS, i)
    write(f'{ROOT}/plg_system_lycoraxalt/language/{tag}/plg_system_lycoraxalt.ini', PLG, i)
    write(f'{ROOT}/plg_system_lycoraxalt/language/{tag}/plg_system_lycoraxalt.sys.ini', PLG, i)
    write(f'{ROOT}/pkg/language/{tag}/pkg_lycoraxalt.sys.ini', PKG, i)
print('ok', len(COM), 'component strings')
