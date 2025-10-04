<?php
// prof.php

// Afficher les dates locales Europe/Paris à partir d'un datetime (supposé UTC)
function format_local_from_utc($datetime, $pattern = 'd/m/Y H:i') {
    try {
        $dt = new DateTime($datetime, new DateTimeZone('UTC'));
        $dt->setTimezone(new DateTimeZone('Europe/Paris'));
        return $dt->format($pattern);
    } catch (Exception $e) {
        return htmlspecialchars($datetime);
    }
}

if ($_POST['action'] == 'view_results') {
    $profCode = trim($_POST['prof_code']);
    
    // Chercher le QCM correspondant au code prof
    $qcmFound = null;
    $qcmId = null;
    
    if (is_dir('data')) {
        $directories = array_filter(glob('data/*'), 'is_dir');
        
        foreach ($directories as $dir) {
            $qcmFile = "$dir/qcm.json";
            if (file_exists($qcmFile)) {
                $qcmData = json_decode(file_get_contents($qcmFile), true);
                if ($qcmData['prof_code'] === $profCode) {
                    $qcmFound = $qcmData;
                    $qcmId = basename($dir);
                    break;
                }
            }
        }
    }
    
    if (!$qcmFound) {
        $error = "Code professeur invalide";
    } else {
        // Charger tous les résultats
        $results = [];
        $resultFiles = glob("data/$qcmId/result_*.json");
        
        foreach ($resultFiles as $resultFile) {
            $resultData = json_decode(file_get_contents($resultFile), true);
            $results[] = $resultData;
        }
        
        // Trier par UID ou nom si disponible
        usort($results, function($a, $b) {
            $nameA = !empty($a['student_name']) ? $a['student_name'] : $a['uid'];
            $nameB = !empty($b['student_name']) ? $b['student_name'] : $b['uid'];
            return strcmp($nameA, $nameB);
        });
        
        // Calculer les statistiques + analyse avancée
        if (!empty($results)) {
            $scores = array_map('floatval', array_column($results, 'score'));
            sort($scores);
            $n = count($scores);
            $avg = $n ? array_sum($scores) / $n : 0;
            // Écart-type (population)
            $variance = 0;
            if ($n > 0) {
                foreach ($scores as $s) { $variance += pow($s - $avg, 2); }
                $variance = $variance / $n;
            }
            $stddev = round(sqrt($variance), 2);
            $median = $n % 2 == 0 ? round(($scores[$n/2 - 1] + $scores[$n/2]) / 2, 1) : $scores[floor($n/2)];
            $minScore = $n ? min($scores) : 0;
            $maxScore = $n ? max($scores) : 0;
            $passCount = 0; // >=10/20
            $distribution = array_fill(0, 21, 0); // 0..20
            foreach ($scores as $s) {
                if ($s >= 10) $passCount++;
                $bin = (int)round(max(0, min(20, $s)));
                $distribution[$bin]++;
            }
            $passRate = $n ? round(($passCount / $n) * 100, 1) : 0;

            $stats = [
                'total_students' => $n,
                'average' => round($avg, 1),
                'min' => $minScore,
                'max' => $maxScore,
                'median' => $median,
                'stddev' => $stddev,
                'pass_rate' => $passRate,
                'distribution' => $distribution,
            ];

            // Analyse par question
            $questionCount = isset($qcmFound['questions']) && is_array($qcmFound['questions']) ? count($qcmFound['questions']) : 0;
            $perQuestion = [];
            for ($i=0; $i<$questionCount; $i++) {
                $perQuestion[$i] = [
                    'index' => $i,
                    'question' => $qcmFound['questions'][$i]['question'] ?? ('Question '.($i+1)),
                    'attempts' => 0,
                    'correct' => 0,
                    'incorrect' => 0,
                    'wrong_counts' => [],
                    'rate' => 0,
                ];
            }
            foreach ($results as $res) {
                if (empty($res['results']) || !is_array($res['results'])) continue;
                foreach ($res['results'] as $r) {
                    // question_number est 1-based d'après l'affichage existant
                    $qi = isset($r['question_number']) ? max(0, ((int)$r['question_number']) - 1) : null;
                    if ($qi === null || !isset($perQuestion[$qi])) continue;
                    $perQuestion[$qi]['attempts']++;
                    if (!empty($r['is_correct'])) {
                        $perQuestion[$qi]['correct']++;
                    } else {
                        $perQuestion[$qi]['incorrect']++;
                        $wa = $r['student_answer'] ?? '(vide)';
                        if (!isset($perQuestion[$qi]['wrong_counts'][$wa])) $perQuestion[$qi]['wrong_counts'][$wa] = 0;
                        $perQuestion[$qi]['wrong_counts'][$wa]++;
                    }
                    // Utiliser l'énoncé présent dans le résultat si disponible
                    if (!empty($r['question'])) $perQuestion[$qi]['question'] = $r['question'];
                }
            }
            foreach ($perQuestion as $i => $pq) {
                $perQuestion[$i]['rate'] = $pq['attempts'] ? round(($pq['correct'] / $pq['attempts']) * 100, 1) : 0;
                // Trier wrong_counts pour obtenir la plus fréquente
                if (!empty($pq['wrong_counts'])) {
                    arsort($perQuestion[$i]['wrong_counts']);
                }
            }

            // Questions à retravailler (les pires taux)
            $worstQuestions = $perQuestion;
            usort($worstQuestions, function($a, $b) {
                return $a['rate'] <=> $b['rate'];
            });
            // Limiter à top 5
            $worstTop = array_slice($worstQuestions, 0, min(5, count($worstQuestions)));
        }
    }
}

if ($_GET['action'] == 'export_csv' && isset($_GET['qcm_id'])) {
    $qcmId = $_GET['qcm_id'];
    $resultFiles = glob("data/$qcmId/result_*.json");
    
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="resultats_qcm_' . $qcmId . '.csv"');
    
    $output = fopen('php://output', 'w');
    
    // En-têtes CSV
    fputcsv($output, ['Identifiant', 'Nom', 'Prénom', 'Note /20', 'Pourcentage', 'Bonnes réponses', 'Total questions', 'Date soumission'], ';');
    
    foreach ($resultFiles as $resultFile) {
        $resultData = json_decode(file_get_contents($resultFile), true);
        fputcsv($output, [
            $resultData['uid'],
            $resultData['student_name'] ?? 'Anonyme',
            $resultData['student_firstname'] ?? '',
            $resultData['score'],
            round(($resultData['correct_answers'] / $resultData['total_questions']) * 100, 1) . '%',
            $resultData['correct_answers'],
            $resultData['total_questions'],
            $resultData['submitted_at']
        ], ';');
    }
    
    fclose($output);
    exit;
}
?>

<!DOCTYPE html>
<html>
<head>
    <meta charset="UTF-8">
    <title>Espace Professeur - Résultats QCM</title>
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <link rel="icon" href="favicon.ico" />
    <link type="image/png" sizes="16x16" rel="icon" href="./icons/icons8-mangue-clr-gls-16.png">
    <link type="image/png" sizes="32x32" rel="icon" href="./icons/icons8-mangue-clr-gls-32.png">
    <link type="image/png" sizes="96x96" rel="icon" href="./icons/icons8-mangue-clr-gls-96.png">
    <link type="image/png" sizes="120x120" rel="icon" href="./icons/icons8-mangue-clr-gls-120.png">
    <style>
        :root { --bg: linear-gradient(135deg, #f59e0b 0%, #f97316 50%, #fb923c 100%); --card:#fff; --text:#0f172a; --muted:#64748b; --border:#e5e7eb; --radius:14px; --primary:#f59e0b; --primary-700:#d97706; --success:#16a34a; }
        html, body { height: 100%; }
        body { margin:0; font-family: system-ui, -apple-system, Segoe UI, Roboto, Ubuntu, Cantarell, Noto Sans, Arial, sans-serif; background: var(--bg); color: var(--text); }
        .page { min-height:100%; display:grid; grid-template-rows:auto 1fr auto; }
        .container { max-width: 1200px; margin: 0 auto; padding: clamp(16px,3vw,28px); }
        .header { color:#fff; text-align:center; padding: clamp(18px,3vw,28px) 0; }
        .header h1 { margin:0; font-size: clamp(24px,5vw,36px); font-weight:800; }
        .header p { margin:6px 0 0; opacity:.95; }
        .card { background: var(--card); border-radius: var(--radius); border:1px solid var(--border); box-shadow: 0 10px 30px rgba(0,0,0,.12); overflow:hidden; }
        .results-section { padding: clamp(16px,2.5vw,24px); }
        .qcm-info { background:#f1f5f9; border:1px solid var(--border); padding: 16px; border-radius: 12px; }
        .stats-grid { display:grid; gap:14px; grid-template-columns: repeat(auto-fit, minmax(220px, 1fr)); margin: 20px 0; }
    .stat-card { background: linear-gradient(135deg, #111827, #1f2937); color:#fff; padding:20px; border-radius:12px; text-align:center; }
        .stat-number { font-size: 28px; font-weight:800; }
        .stat-label { opacity:.95; font-size: 13px; }
        .prof-code-input { font-size:18px; padding:14px; border:2px solid var(--border); border-radius:10px; width: 320px; max-width:100%; text-align:center; letter-spacing:3px; font-family: ui-monospace, SFMono-Regular, Menlo, Monaco, Consolas, 'Liberation Mono', monospace; }
        .btn { background: var(--primary); color:#fff; border:none; padding:12px 18px; border-radius:10px; cursor:pointer; font-weight:700; text-decoration:none; display:inline-block; }
        .btn:hover { background: var(--primary-700); }
        .btn-success { background: var(--success); }
        .error { background:#fee2e2; color:#991b1b; padding:12px; border-radius:10px; border:1px solid #fecaca; margin: 16px 0; }
        .login-section { padding: clamp(18px,2.5vw,24px); text-align:center; }
        .results-table { width:100%; border-collapse: collapse; background:#fff; border-radius:12px; overflow:hidden; border:1px solid var(--border); }
        .results-table th { background:#0f172a; color:#fff; padding:12px; text-align:left; font-weight:700; }
        .results-table td { padding:12px 14px; border-bottom:1px solid var(--border); }
        .results-table tr:hover { background:#f8fafc; }
        .score-cell { font-weight:700; text-align:center; }
        .score-excellent { color:#16a34a; } .score-good { color:#f59e0b; } .score-poor { color:#dc2626; }
        .student-detail { background:#f8fafc; border:1px solid var(--border); border-radius:10px; margin:10px 0; padding:14px; display:none; }
        .student-detail.active { display:block; }
        .question-summary { display:grid; grid-template-columns: repeat(auto-fill, minmax(40px, 1fr)); gap:6px; margin: 12px 0; }
        .question-result { width:40px; height:40px; border-radius:8px; display:flex; align-items:center; justify-content:center; font-weight:800; color:#fff; font-size:14px; }
        .question-correct { background:#16a34a; } .question-incorrect { background:#dc2626; }
        .export-section { background:#f8fafc; padding:16px; border-radius:12px; border:1px solid var(--border); text-align:center; }
        @media (max-width: 768px) { .results-table { font-size:14px; } .results-table th, .results-table td { padding:10px; } }
        .footer { color:#e5e7eb; text-align:center; font-size:12px; padding: 20px 10px; }
    </style>
</head>
<body>
    <div class="page">
        <div class="container header">
            <h1>🎓 Espace Professeur</h1>
            <p>Consultez vos résultats QCM et exportez-les en CSV</p>
        </div>
        <div class="container">
            <div class="card">
                <div class="results-section">
        
        <?php if (!isset($qcmFound)): ?>
            <div class="login-section">
                <h2>🔐 Accès sécurisé</h2>
                <p>Entrez votre code professeur pour consulter les résultats :</p>
                <form method="POST">
                    <input type="hidden" name="action" value="view_results">
                    <input type="text" name="prof_code" class="prof-code-input" placeholder="CODE PROF" required maxlength="10">
                    <div style="height:10px;"></div>
                    <button type="submit" class="btn">Accéder aux résultats</button>
                </form>
                <?php if (isset($error)): ?>
                    <div class="error">⚠️ <?php echo htmlspecialchars($error); ?></div>
                <?php endif; ?>
                <div style="margin-top: 20px; padding: 16px; background: #f1f5f9; border:1px solid var(--border); border-radius: 12px;">
                    <h3>💡 Comment obtenir votre code ?</h3>
                    <p>Le code professeur est généré automatiquement lors de la création de votre QCM.</p>
                    <p>Il est composé de 10 caractères alphanumériques et vous permet d'accéder aux résultats de vos étudiants.</p>
                </div>
            </div>
            
        <?php else: ?>
            <div class="results-section">
                <div class="qcm-info">
                    <h2>📋 <?php echo htmlspecialchars($qcmFound['title']); ?></h2>
                    <p><strong>ID du QCM :</strong> <?php echo htmlspecialchars($qcmId); ?></p>
                    <p><strong>Créé le :</strong> <?php echo format_local_from_utc($qcmFound['created_at'], 'd/m/Y à H:i'); ?></p>
                    <p><strong>Nombre de questions :</strong> <?php echo count($qcmFound['questions']); ?></p>
                </div>
                
                <?php if (!empty($results)): ?>
                    <div class="stats-grid">
                        <div class="stat-card">
                            <div class="stat-number"><?php echo $stats['total_students']; ?></div>
                            <div class="stat-label">Étudiants</div>
                        </div>
                        <div class="stat-card">
                            <div class="stat-number"><?php echo $stats['average']; ?>/20</div>
                            <div class="stat-label">Moyenne</div>
                        </div>
                        <div class="stat-card">
                            <div class="stat-number"><?php echo $stats['min']; ?>/20</div>
                            <div class="stat-label">Note min</div>
                        </div>
                        <div class="stat-card">
                            <div class="stat-number"><?php echo $stats['max']; ?>/20</div>
                            <div class="stat-label">Note max</div>
                        </div>
                        <div class="stat-card">
                            <div class="stat-number"><?php echo $stats['median']; ?>/20</div>
                            <div class="stat-label">Médiane</div>
                        </div>
                        <div class="stat-card">
                            <div class="stat-number"><?php echo $stats['stddev']; ?></div>
                            <div class="stat-label">Écart-type</div>
                        </div>
                        <div class="stat-card">
                            <div class="stat-number"><?php echo $stats['pass_rate']; ?>%</div>
                            <div class="stat-label">Taux de réussite (>=10/20)</div>
                        </div>
                    </div>

                    <div class="card" style="margin: 20px 0; padding: 16px;">
                        <h3>📈 Distribution des notes</h3>
                        <canvas id="chartDistribution" height="100"></canvas>
                    </div>

                    <div class="card" style="margin: 20px 0; padding: 16px;">
                        <h3>🎯 Performance par question</h3>
                        <canvas id="chartPerQuestion" height="120"></canvas>
                    </div>

                    <?php if (!empty($worstTop)): ?>
                    <div class="card" style="margin: 20px 0; padding: 16px;">
                        <h3>🧭 Questions à retravailler (les plus en difficulté)</h3>
                        <?php foreach ($worstTop as $w): ?>
                            <div style="margin:12px 0; padding: 12px; border:1px solid var(--border); border-radius: 10px; background:#fff;">
                                <strong>Q<?php echo $w['index'] + 1; ?> — Taux de réussite: <?php echo $w['rate']; ?>%</strong>
                                <div style="margin-top:6px; color:#0f172a;">📝 <?php echo htmlspecialchars($w['question']); ?></div>
                                <?php if (!empty($w['wrong_counts'])): ?>
                                    <div style="margin-top:8px;">
                                        <em>Réponses incorrectes fréquentes:</em>
                                        <ul style="margin:6px 0 0 18px;">
                                            <?php $c=0; foreach ($w['wrong_counts'] as $ans => $cnt) { if ($c++ >= 3) break; ?>
                                                <li>“<?php echo htmlspecialchars($ans); ?>” — <?php echo $cnt; ?> élève(s)</li>
                                            <?php } ?>
                                        </ul>
                                    </div>
                                <?php endif; ?>
                            </div>
                        <?php endforeach; ?>
                    </div>
                    <?php endif; ?>
                    
                    <div class="export-section">
                        <h3>📊 Export des données</h3>
                        <a href="prof.php?action=export_csv&qcm_id=<?php echo $qcmId; ?>" class="btn btn-success">
                            📥 Télécharger CSV
                        </a>
                    </div>
                    
                    <h3>📊 Résultats détaillés</h3>
                    
                    <table class="results-table">
                        <thead>
                            <tr>
                                <th>Étudiant</th>
                                <th>Note</th>
                                <th>Pourcentage</th>
                                <th>Bonnes réponses</th>
                                <th>Date</th>
                                <th>Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($results as $index => $result): ?>
                                <tr>
                                    <td>
                                        <?php if (!empty($result['student_name']) && !empty($result['student_firstname'])): ?>
                                            <strong><?php echo htmlspecialchars($result['student_firstname'] . ' ' . $result['student_name']); ?></strong>
                                        <?php else: ?>
                                            <strong>Copie anonyme</strong><br>
                                            <small><?php echo htmlspecialchars(substr($result['uid'], 0, 12)); ?>...</small>
                                        <?php endif; ?>
                                    </td>
                                    <td class="score-cell <?php 
                                        if ($result['score'] >= 16) echo 'score-excellent';
                                        elseif ($result['score'] >= 10) echo 'score-good';
                                        else echo 'score-poor';
                                    ?>">
                                        <?php echo $result['score']; ?>/20
                                    </td>
                                    <td class="score-cell">
                                        <?php echo round(($result['correct_answers'] / $result['total_questions']) * 100, 1); ?>%
                                    </td>
                                    <td class="score-cell">
                                        <?php echo $result['correct_answers']; ?>/<?php echo $result['total_questions']; ?>
                                    </td>
                                    <td>
                                        <?php echo format_local_from_utc($result['submitted_at'], 'd/m/Y H:i'); ?>
                                    </td>
                                    <td>
                                        <button class="btn" onclick="toggleDetail(<?php echo $index; ?>)">
                                            Détails
                                        </button>
                                    </td>
                                </tr>
                                <tr>
                                    <td colspan="6">
                                        <div id="detail-<?php echo $index; ?>" class="student-detail">
                                            <h4>Détail des réponses</h4>
                                            <div class="question-summary">
                                                <?php foreach ($result['results'] as $qIndex => $questionResult): ?>
                                                    <div class="question-result <?php echo $questionResult['is_correct'] ? 'question-correct' : 'question-incorrect'; ?>" 
                                                         title="Question <?php echo $qIndex + 1; ?> : <?php echo $questionResult['is_correct'] ? 'Correct' : 'Incorrect'; ?>">
                                                        <?php echo $qIndex + 1; ?>
                                                    </div>
                                                <?php endforeach; ?>
                                            </div>
                                            
                                            <h5>Réponses incorrectes :</h5>
                                            <?php 
                                            $incorrectCount = 0;
                                            foreach ($result['results'] as $questionResult): 
                                                if (!$questionResult['is_correct']):
                                                    $incorrectCount++;
                                            ?>
                                                <div style="margin: 10px 0; padding: 10px; background: #fff3cd; border-radius: 5px;">
                                                    <strong>Q<?php echo $questionResult['question_number']; ?> :</strong> 
                                                    <?php echo htmlspecialchars($questionResult['question']); ?><br>
                                                    <span style="color: #dc3545;">❌ Réponse donnée :</span> 
                                                    <?php echo htmlspecialchars($questionResult['student_answer']); ?><br>
                                                    <span style="color: #28a745;">✅ Bonne réponse :</span> 
                                                    <?php echo htmlspecialchars($questionResult['correct_answer']); ?>
                                                </div>
                                            <?php 
                                                endif;
                                            endforeach; 
                                            
                                            if ($incorrectCount == 0):
                                            ?>
                                                <p style="color: #28a745; font-weight: bold;">🎉 Toutes les réponses sont correctes !</p>
                                            <?php endif; ?>
                                        </div>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                    
                <?php else: ?>
                    <div style="text-align: center; padding: 40px; color: #666;">
                        <h3>📝 Aucun résultat pour le moment</h3>
                        <p>Les résultats apparaîtront ici dès que vos étudiants auront soumis leurs réponses.</p>
                    </div>
                <?php endif; ?>
                
                <div style="text-align: center; margin-top: 40px;">
                    <a href="prof.php" class="btn">🔄 Nouveau code professeur</a>
                </div>
            </div>
        <?php endif; ?>
                </div>
            </div>
        </div>
        <div class="footer">© <?php echo date('Y'); ?> – Espace Professeur</div>
    </div>

    <script>
        // Injecter les données nécessaires côté JS
    let distributionData = [];
    <?php if (!empty($stats)): ?>
    distributionData = <?php echo json_encode(array_values($stats['distribution'])); ?>;
    <?php endif; ?>

    let perQuestionLabels = [];
    let perQuestionRates = [];
    <?php if (isset($perQuestion) && is_array($perQuestion)): ?>
    perQuestionLabels = <?php echo json_encode(array_map(function($pq){ return 'Q'.($pq['index']+1); }, $perQuestion)); ?>;
    perQuestionRates = <?php echo json_encode(array_map(function($pq){ return $pq['rate']; }, $perQuestion)); ?>;
    <?php endif; ?>

        // Charger Chart.js dynamiquement
        (function(){
            const s = document.createElement('script');
            s.src = 'https://cdn.jsdelivr.net/npm/chart.js@4.4.1/dist/chart.umd.min.js';
            s.onload = function(){
                try {
                    const ctx1 = document.getElementById('chartDistribution');
                    if (ctx1 && distributionData.length){
                        new Chart(ctx1, {
                            type: 'bar',
                            data: {
                                labels: Array.from({length:21}, (_,i)=> i.toString()),
                                datasets: [{
                                    label: 'Nombre d’élèves',
                                    data: distributionData,
                                    backgroundColor: 'rgba(37,99,235,0.6)'
                                }]
                            },
                            options: {
                                responsive: true,
                                plugins: { legend: { display: false } },
                                scales: { x: { title: { display: true, text: 'Note (/20)' } }, y: { beginAtZero:true } }
                            }
                        });
                    }

                    const ctx2 = document.getElementById('chartPerQuestion');
                    if (ctx2 && perQuestionRates.length){
                        new Chart(ctx2, {
                            type: 'bar',
                            data: {
                                labels: perQuestionLabels,
                                datasets: [{
                                    label: 'Taux de réussite (%)',
                                    data: perQuestionRates,
                                    backgroundColor: perQuestionRates.map(v => v>=70 ? 'rgba(22,163,74,0.6)' : v>=40 ? 'rgba(245,158,11,0.6)' : 'rgba(220,38,38,0.6)')
                                }]
                            },
                            options: {
                                responsive: true,
                                plugins: { legend: { display: false } },
                                scales: { y: { beginAtZero:true, max:100 } }
                            }
                        });
                    }
                } catch (e) { console.error('Chart rendering error', e); }
            };
            document.head.appendChild(s);
        })();
    
        function toggleDetail(index) {
            const detail = document.getElementById('detail-' + index);
            const isActive = detail.classList.contains('active');
            
            // Fermer tous les détails
            document.querySelectorAll('.student-detail').forEach(d => {
                d.classList.remove('active');
            });
            
            // Ouvrir/fermer le détail cliqué
            if (!isActive) {
                detail.classList.add('active');
            }
        }
    </script>
</body>
</html>