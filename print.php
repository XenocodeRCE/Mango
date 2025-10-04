<?php
// print.php

$qcmId = $_GET['id'] ?? '';
if (empty($qcmId)) {
    die('ID QCM manquant');
}

$qcmFile = "data/$qcmId/qcm.json";
if (!file_exists($qcmFile)) {
    die('QCM introuvable');
}

$qcmData = json_decode(file_get_contents($qcmFile), true);

function generateId($length = 12) {
    return substr(str_shuffle('0123456789abcdefghijklmnopqrstuvwxyz'), 0, $length);
}

function encodeAnswers($answers) {
    $base4String = '';
    foreach($answers as $answer) {
        $base4String .= ($answer - 1);
    }
    
    $decimal = base_convert($base4String, 4, 10);
    $base36 = base_convert($decimal, 10, 36);
    
    return strtoupper($base36);
}

// Récupération du nombre de copies à générer
$studentCount = intval($_GET['count'] ?? 1);

// Génération automatique des copies
$copies = [];

for ($copyNumber = 1; $copyNumber <= $studentCount; $copyNumber++) {
    // Générer UID unique pour cette copie
    $uid = generateId(12) . '_copy' . $copyNumber . '_' . time() . '_' . rand(1000,9999);
    
    // Randomiser questions et réponses
    $questions = $qcmData['questions'];
    $questionOrder = range(0, count($questions) - 1);
    shuffle($questionOrder);
    
    $studentQcm = [
        'uid' => $uid,
        'qcm_id' => $qcmId,
        'student_name' => '',
        'student_firstname' => '',
        'copy_number' => $copyNumber,
        'created_at' => date('Y-m-d H:i:s'),
        'question_order' => $questionOrder,
        'questions' => [],
        'mapping' => [],
        'conversion_table' => []
    ];
    
    $correctAnswers = [];
    
    foreach ($questionOrder as $index => $originalIndex) {
        $originalQuestion = $questions[$originalIndex];
        
        // Randomiser les choix
        $choiceOrder = range(0, count($originalQuestion['choices']) - 1);
        shuffle($choiceOrder);
        
        $responseCodes = ['1', '2', '3', '4'];
        
        $studentQuestion = [
            'question' => $originalQuestion['question'],
            'choices' => [],
            'response_codes' => $responseCodes,
            'choice_order' => $choiceOrder
        ];
        
        // Réorganiser les choix
        foreach ($choiceOrder as $i => $originalChoiceIndex) {
            $studentQuestion['choices'][] = $originalQuestion['choices'][$originalChoiceIndex];
        }
        
        $studentQcm['questions'][] = $studentQuestion;
        
        // Mapping pour correction
        $correctChoiceIndex = array_search($originalQuestion['correct_answer'], $originalQuestion['choices']);
        $newCorrectIndex = array_search($correctChoiceIndex, $choiceOrder);
        $correctCode = $responseCodes[$newCorrectIndex];
        
        $correctAnswers[] = intval($correctCode);
        
        $studentQcm['mapping'][] = [
            'original_question_index' => $originalIndex,
            'student_question_index' => $index,
            'correct_response_code' => $correctCode,
            'explanation' => $originalQuestion['explanation']
        ];
    }
    
    // Générer le code de correction
    $correctionCode = encodeAnswers($correctAnswers);
    
    // Créer la table de correspondance (séquence réponses -> code base36)
    $conversionTable = [];
    for ($i = 0; $i < 32; $i++) { // Quelques exemples pour la table
        $randomAnswers = [];
        for ($j = 0; $j < count($correctAnswers); $j++) {
            $randomAnswers[] = rand(1, 4);
        }
        $randomCode = encodeAnswers($randomAnswers);
        $conversionTable[] = [
            'sequence' => implode('', $randomAnswers),
            'code' => $randomCode
        ];
    }
    
    // Ajouter la bonne réponse dans la table
    $conversionTable[] = [
        'sequence' => implode('', $correctAnswers),
        'code' => $correctionCode
    ];
    
    // Mélanger la table pour masquer la bonne réponse
    shuffle($conversionTable);
    $studentQcm['conversion_table'] = array_slice($conversionTable, 0, 20); // Garder 20 entrées
    
    // Sauvegarder
    $qcmDir = "data/$qcmId";
    if (!file_exists($qcmDir)) {
        mkdir($qcmDir, 0777, true);
    }
    file_put_contents("$qcmDir/$uid.json", json_encode($studentQcm, JSON_PRETTY_PRINT));
    
    $copies[] = $studentQcm;
}

$generated = true;
?>

<!DOCTYPE html>
<html>
<head>
    <meta charset="UTF-8">
    <title>Impression QCM - <?php echo htmlspecialchars($qcmData['title']); ?></title>
    <link rel="icon" href="favicon.ico" />
    <link type="image/png" sizes="16x16" rel="icon" href="./icons/icons8-mangue-clr-gls-16.png">
    <link type="image/png" sizes="32x32" rel="icon" href="./icons/icons8-mangue-clr-gls-32.png">
    <link type="image/png" sizes="96x96" rel="icon" href="./icons/icons8-mangue-clr-gls-96.png">
    <link type="image/png" sizes="120x120" rel="icon" href="./icons/icons8-mangue-clr-gls-120.png">
    <style>
        /* Styles pour l'écran */
        .screen-only {
            display: block;
            font-family: Arial, sans-serif;
            max-width: 800px;
            margin: 0 auto;
            padding: 20px;
        }
        
        .form-section {
            background: #f8f9fa;
            padding: 20px;
            border-radius: 8px;
            margin-bottom: 20px;
        }
        
        .student-list {
            width: 100%;
            height: 200px;
            font-family: monospace;
            padding: 10px;
            border: 1px solid #ddd;
            border-radius: 4px;
        }
        
        .btn {
            background: #f59e0b;
            color: white;
            border: none;
            padding: 12px 24px;
            font-size: 16px;
            border-radius: 4px;
            cursor: pointer;
            margin: 10px 5px;
        }
        
        .btn:hover {
            background: #d97706;
        }
        
        .btn-print {
            background: #16a34a;
        }
        
        .success {
            background: #d4edda;
            color: #155724;
            padding: 15px;
            border-radius: 4px;
            margin: 15px 0;
        }
        
        /* Styles pour l'impression */
        @media print {
            .screen-only { display: none !important; }
            
            body {
                margin: 0;
                padding: 0;
                font-family: 'Arial', sans-serif;
                font-size: 11px;
                line-height: 1.2;
            }
            
            .qcm-page {
                width: 210mm;
                min-height: 297mm;
                margin: 0;
                padding: 15mm;
                box-sizing: border-box;
                page-break-after: always;
                display: block;
            }
            
            .qcm-page:last-child {
                page-break-after: auto;
            }
            
            .qcm-header {
                display: flex;
                justify-content: space-between;
                align-items: flex-start;
                margin-bottom: 20px;
                border-bottom: 2px solid #000;
                padding-bottom: 15px;
            }
            
            .student-info {
                flex: 1;
            }
            
            .student-info h2 {
                margin: 0 0 10px 0;
                font-size: 16px;
                font-weight: bold;
            }
            
            .info-line {
                margin: 8px 0;
                font-size: 12px;
            }
            
            .qr-section {
                text-align: right;
                flex-shrink: 0;
                margin-left: 20px;
            }
            
            .qr-code {
                width: 80px;
                height: 80px;
                border: 1px solid #000;
                background: #f0f0f0;
                display: flex;
                align-items: center;
                justify-content: center;
                font-size: 8px;
                margin-bottom: 5px;
            }
            
            .instructions {
                background: #f8f9fa;
                padding: 10px;
                border: 1px solid #ddd;
                margin-bottom: 20px;
                font-size: 10px;
            }
            
            .questions-container {
                columns: 2;
                column-gap: 20px;
                column-fill: balance;
            }
            
            .question-block {
                break-inside: avoid;
                page-break-inside: avoid;
                margin-bottom: 15px;
                border: 1px solid #ddd;
                padding: 10px;
                background: #fff;
            }
            
            .question-number {
                font-weight: bold;
                margin-bottom: 8px;
                font-size: 12px;
            }
            
            .question-text {
                margin-bottom: 10px;
                line-height: 1.3;
            }
            
            .choices {
                margin-left: 10px;
            }
            
            .choice {
                margin: 6px 0;
                display: flex;
                align-items: flex-start;
            }
            
            .choice-box {
                width: 12px;
                height: 12px;
                border: 2px solid #000;
                margin-right: 8px;
                flex-shrink: 0;
                margin-top: 2px;
            }
            
            .choice-code {
                font-weight: bold;
                margin-right: 8px;
                min-width: 15px;
            }
            
            .choice-text {
                flex: 1;
                line-height: 1.2;
            }
            
            .conversion-table {
                margin-top: 20px;
                page-break-inside: avoid;
            }
            
            .conversion-title {
                font-weight: bold;
                margin-bottom: 10px;
                text-align: center;
                font-size: 12px;
            }
            
            .table-grid {
                display: grid;
                grid-template-columns: repeat(4, 1fr);
                gap: 5px;
                font-family: monospace;
                font-size: 9px;
            }
            
            .table-entry {
                border: 1px solid #000;
                padding: 3px;
                text-align: center;
                background: #f8f9fa;
            }
            
            .table-header {
                background: #333;
                color: white;
                font-weight: bold;
            }
        }
        
        /* Styles cachés par défaut pour l'impression */
        .print-only {
            display: none;
        }
        
        @media print {
            .print-only {
                display: block;
            }
        }
    </style>
</head>
<body>
    <!-- Interface de génération (visible à l'écran uniquement) -->
    <div class="screen-only">
        <h1>📄 Impression QCM</h1>
        <h2><?php echo htmlspecialchars($qcmData['title']); ?></h2>
        
        <div class="success">
            ✅ <strong><?php echo count($copies); ?> copies générées avec succès !</strong>
            <br>Cliquez sur "Imprimer" pour générer le PDF via votre navigateur.
        </div>
        
        <div style="text-align: center; margin: 20px 0;">
            <button onclick="window.print()" class="btn btn-print">🖨️ Imprimer toutes les copies</button>
            <a href="create.php" class="btn">🔄 Retour</a>
        </div>
        
        <div style="background: #e8f4f8; padding: 15px; border-radius: 8px; margin: 20px 0;">
            <h4>💡 Instructions d'impression :</h4>
            <ol>
                <li>Cliquez sur "Imprimer"</li>
                <li>Choisissez "Enregistrer au format PDF" comme destination</li>
                <li>Vérifiez que "Plus de paramètres" → "Graphiques" est coché</li>
                <li>Cliquez sur "Enregistrer"</li>
            </ol>
        </div>
        
        <div style="background: #fff3cd; padding: 15px; border-radius: 8px; margin: 20px 0;">
            <h4>🔒 Conformité RGPD :</h4>
            <p>Aucune donnée personnelle (nom, prénom) n'est stockée. Chaque copie possède un identifiant unique anonyme.</p>
        </div>
    </div>
    
    <!-- Contenu d'impression (masqué à l'écran) -->
    <?php if (isset($copies)): ?>
        <div class="print-only">
            <?php foreach ($copies as $copy): ?>
                <div class="qcm-page">
                    <!-- En-tête -->
                    <div class="qcm-header">
                        <div class="student-info">
                            <h2><?php echo htmlspecialchars($qcmData['title']); ?></h2>
                            <div class="info-line"><strong>Merci d'écrire en CAPITALES</strong></div>
                            <div class="info-line">Nom : ________________________________</div>
                            <div class="info-line">Prénom : ________________________________</div>
                            <div class="info-line">Classe : ________________________________</div>
                            <div class="info-line" style="margin-top: 15px;"><strong>Coloriez en NOIR les bonnes réponses</strong></div>
                        </div>
                        <div class="qr-section">
                            <?php 
                                $qrUrl = "qcm.php?id=" . urlencode($qcmId) . "&uid=" . urlencode($copy['uid']);
                                $fullUrl = (isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on' ? 'https' : 'http') . '://' . $_SERVER['HTTP_HOST'] . dirname($_SERVER['REQUEST_URI']) . '/' . $qrUrl;
                                $qrApiUrl = "https://api.qrserver.com/v1/create-qr-code/?size=80x80&data=" . urlencode($fullUrl);
                            ?>
                            <img src="<?php echo $qrApiUrl; ?>" alt="QR Code" style="width: 80px; height: 80px; border: 1px solid #000;">
                            <div style="font-size: 8px; text-align: center; word-break: break-all; max-width: 80px;">
                                Copie #<?php echo $copy['copy_number']; ?><br>
                                <?php echo substr($copy['uid'], 0, 12); ?>
                            </div>
                        </div>
                    </div>
                    
                    <!-- Instructions -->
                    <div class="instructions">
                        <strong>Instructions :</strong>
                        <ul>
                            <li>Pour chaque question, coloriez complètement la case correspondant à votre réponse.</li>
                            <li>Notez le <strong>chiffre</strong> (1, 2, 3 ou 4) associé à votre réponse.</li>
                            <li>À la fin, <strong>écrivez à la suite</strong> tous les chiffres (dans l'ordre des questions) pour former <strong>votre code</strong>.</li>
                            <li>Exemple (4 questions) : réponses 1,3,2,4 → code <strong>1324</strong>.</li>
                        </ul>
                        <div style="text-align:center; font-size:11px; margin-top:8px;"><strong>Votre code contiendra <?php echo count($copy['questions']); ?> chiffres.</strong></div>
                        Rendez-vous sur le lien/QR de la copie, saisissez vos nom/prénom et ce code pour obtenir la correction.
                    </div>
                    
                    <!-- Questions -->
                    <div class="questions-container">
                        <?php 
                        $questionsPerPage = count($copy['questions']);
                        $midPoint = ceil($questionsPerPage / 2);
                        
                        for ($i = 0; $i < $questionsPerPage; $i++): 
                            $question = $copy['questions'][$i];
                        ?>
                            <div class="question-block">
                                <div class="question-number">
                                    <?php echo ($i + 1); ?>. <?php echo htmlspecialchars($question['question']); ?>
                                </div>
                                <div class="choices">
                                    <?php foreach ($question['choices'] as $choiceIndex => $choice): ?>
                                        <div class="choice">
                                            <div class="choice-box"></div>
                                            <div class="choice-code"><?php echo $question['response_codes'][$choiceIndex]; ?></div>
                                            <div class="choice-text"><?php echo htmlspecialchars($choice); ?></div>
                                        </div>
                                    <?php endforeach; ?>
                                </div>
                            </div>
                        <?php endfor; ?>
                    </div>
                    
                    <!-- Rappel du code à saisir -->
                    <div class="conversion-table">
                        <div class="conversion-title">VOTRE CODE = enchaînez les chiffres 1 à 4 de vos réponses</div>
                        <div style="text-align:center; font-size: 11px;">
                            Exemple pour 6 questions : réponses 2,1,3,4,2,1 → code <strong>213421</strong>
                        </div>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</body>
</html>