<?php
// G-soft - Plateforme de téléchargement optimisée
error_reporting(E_ALL);
ini_set('display_errors', 1);
ini_set('max_execution_time', 0);
ini_set('memory_limit', '1G');

// Configuration des chemins
define('DOWNLOAD_DIR', 'downloads/');
define('TEMP_DIR', 'temp/');
define('YT_DLP_PATH', 'C:\\wamp64\\bin\\yt-dlp.exe');
define('FFMPEG_PATH', 'C:\\wamp64\\bin\\ffmpeg.exe');

// Création des dossiers nécessaires
if (!file_exists(DOWNLOAD_DIR)) mkdir(DOWNLOAD_DIR, 0777, true);
if (!file_exists(TEMP_DIR)) mkdir(TEMP_DIR, 0777, true);

// Vérification des dépendances
$yt_dlp_exists = file_exists(YT_DLP_PATH);
$ffmpeg_exists = file_exists(FFMPEG_PATH);

// Plateformes supportées
$supported_platforms = [
    'youtube.com', 'youtu.be', 'tiktok.com', 'vm.tiktok.com',
    'instagram.com', 'facebook.com', 'fb.watch', 'twitter.com',
    'x.com', 'vimeo.com', 'dailymotion.com'
];

// Fonctions utilitaires corrigées
function sanitize_filename($filename) {
    if ($filename === null) {
        return 'download_' . time();
    }
    
    // Correction de l'expression régulière - échappement correct
    $filename = preg_replace('/[<>:"\/\\\\|?*]/', '_', $filename);
    $filename = preg_replace('/[\x00-\x1F\x7F]/', '', $filename);
    $filename = preg_replace('/\s+/', '_', $filename);
    
    return mb_substr(trim($filename), 0, 100, 'UTF-8');
}

function format_size($bytes) {
    if ($bytes >= 1073741824) return number_format($bytes / 1073741824, 2) . ' GB';
    if ($bytes >= 1048576) return number_format($bytes / 1048576, 2) . ' MB';
    if ($bytes >= 1024) return number_format($bytes / 1024, 2) . ' KB';
    return $bytes . ' B';
}

function validate_url($url) {
    global $supported_platforms;
    if (!filter_var($url, FILTER_VALIDATE_URL)) return false;
    
    foreach ($supported_platforms as $platform) {
        if (strpos($url, $platform) !== false) return true;
    }
    return false;
}

function get_video_info($url) {
    $command = '"' . YT_DLP_PATH . '" --skip-download --print-json --no-warnings --socket-timeout 30 "' . $url . '" 2>nul';
    
    $process = popen($command, 'r');
    $output = '';
    
    if ($process) {
        while (!feof($process)) {
            $output .= fread($process, 4096);
        }
        pclose($process);
    }
    
    if ($output) {
        $info = json_decode(trim($output), true);
        if (json_last_error() === JSON_ERROR_NONE && is_array($info)) {
            return $info;
        }
    }
    return false;
}

function download_media($url, $format, $media_type, $quality = 'best') {
    $timestamp = time();
    $temp_file = TEMP_DIR . 'download_' . $timestamp . '.%(ext)s';
    
    // Options optimisées
    $common_options = '--no-part --no-warnings --ignore-errors --no-playlist --retries 3';
    
    if ($media_type === 'audio') {
        $audio_quality = ($quality === 'best') ? '0' : $quality;
        $command = '"' . YT_DLP_PATH . '" ' . $common_options . ' --extract-audio --audio-format mp3 --audio-quality ' . $audio_quality . ' -o "' . $temp_file . '" "' . $url . '" 2>&1';
    } else {
        switch($format) {
            case 'best':
                $format_selector = 'best[filesize<?2G]/best';
                break;
            case 'worst':
                $format_selector = 'worst';
                break;
            case 'hd720':
                $format_selector = 'best[height<=720]/best';
                break;
            case 'hd1080':
                $format_selector = 'best[height<=1080]/best';
                break;
            default:
                $format_selector = $format;
        }
        
        $command = '"' . YT_DLP_PATH . '" ' . $common_options . ' -f "' . $format_selector . '" -o "' . $temp_file . '" "' . $url . '" 2>&1';
    }
    
    $start_time = time();
    $output = shell_exec($command);
    
    // Recherche du fichier téléchargé
    $pattern = str_replace('%(ext)s', '*', $temp_file);
    $files = glob($pattern);
    
    if (!empty($files)) {
        $downloaded_file = $files[0];
        $file_ext = pathinfo($downloaded_file, PATHINFO_EXTENSION);
        
        // Obtenir le nom du fichier
        $info = get_video_info($url);
        $safe_title = $info && isset($info['title']) ? sanitize_filename($info['title']) : 'download_' . $timestamp;
        
        $final_ext = ($media_type === 'audio') ? 'mp3' : $file_ext;
        $final_filename = $safe_title . '.' . $final_ext;
        $final_path = DOWNLOAD_DIR . $final_filename;
        
        // S'assurer que le nom est unique
        $counter = 1;
        while (file_exists($final_path)) {
            $final_filename = $safe_title . '_' . $counter . '.' . $final_ext;
            $final_path = DOWNLOAD_DIR . $final_filename;
            $counter++;
        }
        
        if (rename($downloaded_file, $final_path)) {
            return [
                'success' => true,
                'file_path' => $final_path,
                'file_name' => $final_filename,
                'file_size' => filesize($final_path),
                'download_time' => time() - $start_time
            ];
        }
    }
    
    return ['success' => false, 'error' => 'Échec du téléchargement. Vérifiez l\'URL et réessayez.', 'debug' => $output];
}

// Variables d'état
$error = '';
$success = '';
$download_info = [];
$video_info = null;
$show_video_info = false;

// Traitement du formulaire
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (isset($_POST['url']) && !isset($_POST['confirm_download'])) {
        $url = trim($_POST['url']);
        
        if (validate_url($url)) {
            if (!$yt_dlp_exists) {
                $error = "yt-dlp n'est pas installé dans C:\\wamp64\\bin\\yt-dlp.exe";
            } else {
                $video_info = get_video_info($url);
                if ($video_info) {
                    $show_video_info = true;
                } else {
                    $error = "Impossible de récupérer les informations de cette vidéo.";
                }
            }
        } else {
            $error = "URL non supportée. Utilisez YouTube, TikTok, Instagram, Facebook, Twitter ou Vimeo.";
        }
    } 
    elseif (isset($_POST['confirm_download'])) {
        $url = trim($_POST['url']);
        $format = $_POST['format'] ?? 'best';
        $media_type = $_POST['media_type'] ?? 'video';
        $quality = $_POST['quality'] ?? 'best';
        
        if (validate_url($url)) {
            if (!$yt_dlp_exists) {
                $error = "yt-dlp n'est pas installé.";
            } elseif ($media_type === 'audio' && !$ffmpeg_exists) {
                $error = "FFmpeg n'est pas installé (requis pour l'audio MP3).";
            } else {
                set_time_limit(0);
                $result = download_media($url, $format, $media_type, $quality);
                
                if ($result['success']) {
                    $success = "Téléchargement réussi en " . $result['download_time'] . " secondes!";
                    $download_info = $result;
                } else {
                    $error = $result['error'];
                }
            }
        } else {
            $error = "URL invalide.";
        }
    }
}

// Nettoyage des anciens fichiers
$temp_files = glob(TEMP_DIR . '*');
foreach ($temp_files as $temp_file) {
    if (filemtime($temp_file) < time() - 7200) {
        @unlink($temp_file);
    }
}

$download_files = glob(DOWNLOAD_DIR . '*');
foreach ($download_files as $download_file) {
    if (filemtime($download_file) < time() - 172800) {
        @unlink($download_file);
    }
}
?>

<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>G-soft - Téléchargeur de médias</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }
        
        body {
            font-family: system-ui, -apple-system, sans-serif;
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            min-height: 100vh;
            color: #333;
        }
        
        .container {
            max-width: 800px;
            margin: 0 auto;
            padding: 2rem 1rem;
        }
        
        .header {
            text-align: center;
            color: white;
            margin-bottom: 2rem;
        }
        
        .header h1 {
            font-size: 3rem;
            margin-bottom: 0.5rem;
            font-weight: 700;
        }
        
        .header p {
            font-size: 1.1rem;
            opacity: 0.9;
        }
        
        .main-card {
            background: white;
            border-radius: 20px;
            padding: 2rem;
            box-shadow: 0 20px 40px rgba(0,0,0,0.1);
        }
        
        .form-group {
            margin-bottom: 1.5rem;
        }
        
        .form-label {
            display: block;
            margin-bottom: 0.5rem;
            font-weight: 600;
            color: #374151;
        }
        
        .form-input {
            width: 100%;
            padding: 1rem;
            border: 2px solid #e5e7eb;
            border-radius: 10px;
            font-size: 1rem;
            transition: border-color 0.3s;
        }
        
        .form-input:focus {
            outline: none;
            border-color: #667eea;
        }
        
        .btn {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 0.5rem;
            padding: 1rem 2rem;
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
            border: none;
            border-radius: 10px;
            font-size: 1rem;
            font-weight: 600;
            cursor: pointer;
            transition: transform 0.3s;
            text-decoration: none;
        }
        
        .btn:hover {
            transform: translateY(-2px);
        }
        
        .btn-full {
            width: 100%;
        }
        
        .btn-secondary {
            background: #6b7280;
        }
        
        .alert {
            padding: 1rem;
            border-radius: 10px;
            margin-bottom: 1.5rem;
            display: flex;
            align-items: center;
            gap: 0.5rem;
        }
        
        .alert-error {
            background: #fef2f2;
            color: #991b1b;
            border: 1px solid #fecaca;
        }
        
        .alert-success {
            background: #f0fdf4;
            color: #166534;
            border: 1px solid #bbf7d0;
        }
        
        .options-grid {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 1rem;
            margin-bottom: 1.5rem;
        }
        
        .video-preview {
            background: #f9fafb;
            border-radius: 15px;
            padding: 1.5rem;
            margin: 1.5rem 0;
        }
        
        .video-thumbnail {
            width: 100%;
            max-width: 400px;
            border-radius: 10px;
            margin-bottom: 1rem;
        }
        
        .video-title {
            font-size: 1.2rem;
            font-weight: 600;
            margin-bottom: 1rem;
            line-height: 1.4;
        }
        
        .video-meta {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 1rem;
            margin-bottom: 1rem;
            font-size: 0.9rem;
            color: #6b7280;
        }
        
        .meta-item {
            display: flex;
            align-items: center;
            gap: 0.5rem;
        }
        
        .download-result {
            background: linear-gradient(135deg, #ecfdf5 0%, #f0fdf4 100%);
            border-radius: 15px;
            padding: 1.5rem;
            margin-top: 1.5rem;
        }
        
        .result-info {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 1rem;
            margin: 1rem 0;
        }
        
        .info-item {
            display: flex;
            flex-direction: column;
            gap: 0.25rem;
        }
        
        .info-label {
            font-size: 0.85rem;
            color: #6b7280;
            font-weight: 500;
        }
        
        .info-value {
            font-weight: 600;
            color: #111827;
        }
        
        .flex-buttons {
            display: flex;
            gap: 1rem;
            margin-top: 1.5rem;
        }
        
        .loading-overlay {
            position: fixed;
            top: 0;
            left: 0;
            right: 0;
            bottom: 0;
            background: rgba(255, 255, 255, 0.95);
            display: none;
            align-items: center;
            justify-content: center;
            z-index: 1000;
        }
        
        .loading-content {
            text-align: center;
            padding: 2rem;
        }
        
        .spinner {
            width: 50px;
            height: 50px;
            border: 4px solid #e5e7eb;
            border-left: 4px solid #667eea;
            border-radius: 50%;
            animation: spin 1s linear infinite;
            margin: 0 auto 1rem;
        }
        
        @keyframes spin {
            0% { transform: rotate(0deg); }
            100% { transform: rotate(360deg); }
        }
        
        .size-warning {
            background: #fffbeb;
            border: 1px solid #fcd34d;
            color: #92400e;
            padding: 1rem;
            border-radius: 8px;
            margin: 1rem 0;
            font-size: 0.9rem;
        }
        
        @media (max-width: 768px) {
            .header h1 {
                font-size: 2rem;
            }
            
            .options-grid {
                grid-template-columns: 1fr;
            }
            
            .flex-buttons {
                flex-direction: column;
            }
            
            .video-meta {
                grid-template-columns: 1fr;
            }
        }
    </style>
</head>

<body>
    <div class="container">
        <div class="header">
            <h1><i class="fas fa-download"></i> G-soft</h1>
            <p>Téléchargeur optimisé pour gros fichiers</p>
        </div>
        
        <div class="main-card">
            <?php if ($error): ?>
                <div class="alert alert-error">
                    <i class="fas fa-exclamation-triangle"></i>
                    <?php echo htmlspecialchars($error); ?>
                </div>
            <?php endif; ?>
            
            <?php if ($success): ?>
                <div class="alert alert-success">
                    <i class="fas fa-check-circle"></i>
                    <?php echo htmlspecialchars($success); ?>
                </div>
            <?php endif; ?>
            
            <?php if (!$show_video_info): ?>
            <form method="POST" id="searchForm">
                <div class="form-group">
                    <label class="form-label" for="url">
                        <i class="fas fa-link"></i> URL de la vidéo
                    </label>
                    <input type="url" 
                           id="url" 
                           name="url" 
                           class="form-input"
                           placeholder="https://www.youtube.com/watch?v=..." 
                           required 
                           value="<?php echo isset($_POST['url']) ? htmlspecialchars($_POST['url']) : ''; ?>">
                </div>
                
                <div class="options-grid">
                    <div class="form-group">
                        <label class="form-label" for="media_type">
                            <i class="fas fa-file-video"></i> Type
                        </label>
                        <select id="media_type" name="media_type" class="form-input">
                            <option value="video" <?php echo (isset($_POST['media_type']) && $_POST['media_type'] === 'video') ? 'selected' : ''; ?>>
                                Vidéo
                            </option>
                            <option value="audio" <?php echo (isset($_POST['media_type']) && $_POST['media_type'] === 'audio') ? 'selected' : ''; ?>>
                                Audio MP3
                            </option>
                        </select>
                    </div>
                    
                    <div class="form-group" id="quality-options">
                        <label class="form-label" for="format">
                            <i class="fas fa-cog"></i> Qualité
                        </label>
                        <select id="format" name="format" class="form-input">
                            <option value="best">Meilleure qualité</option>
                            <option value="hd1080">Full HD 1080p</option>
                            <option value="hd720">HD 720p</option>
                            <option value="worst">Taille minimale</option>
                        </select>
                        <select id="quality" name="quality" class="form-input" style="display: none;">
                            <option value="best">Meilleure qualité</option>
                            <option value="5">Qualité standard</option>
                            <option value="9">Taille réduite</option>
                        </select>
                    </div>
                </div>
                
                <div class="size-warning">
                    <i class="fas fa-info-circle"></i>
                    <strong>Info:</strong> Les fichiers volumineux peuvent prendre plusieurs minutes à télécharger.
                </div>
                
                <button type="submit" class="btn btn-full" id="searchBtn">
                    <i class="fas fa-search"></i>
                    Analyser la vidéo
                </button>
            </form>
            <?php endif; ?>
            
            <?php if ($show_video_info && $video_info): ?>
            <div class="video-preview">
                <?php if (isset($video_info['thumbnail'])): ?>
                <img src="<?php echo htmlspecialchars($video_info['thumbnail']); ?>" 
                      alt="Miniature" 
                      class="video-thumbnail"
                      onerror="this.style.display='none'">
                <?php endif; ?>
                
                <h3 class="video-title"><?php echo htmlspecialchars($video_info['title'] ?? 'Titre non disponible'); ?></h3>
                
                <div class="video-meta">
                    <div class="meta-item">
                        <i class="fas fa-clock"></i>
                        <span>
                            <?php 
                            if (isset($video_info['duration'])) {
                                $duration = $video_info['duration'];
                                $hours = floor($duration / 3600);
                                $minutes = floor(($duration % 3600) / 60);
                                $seconds = $duration % 60;
                                
                                if ($hours > 0) {
                                    echo sprintf("%d:%02d:%02d", $hours, $minutes, $seconds);
                                } else {
                                    echo sprintf("%d:%02d", $minutes, $seconds);
                                }
                            } else {
                                echo "Durée inconnue";
                            }
                            ?>
                        </span>
                    </div>
                    
                    <div class="meta-item">
                        <i class="fas fa-user"></i>
                        <span><?php echo htmlspecialchars($video_info['uploader'] ?? 'Créateur inconnu'); ?></span>
                    </div>
                </div>
                
                <form method="POST" id="downloadForm">
                    <input type="hidden" name="url" value="<?php echo htmlspecialchars($_POST['url']); ?>">
                    <input type="hidden" name="media_type" value="<?php echo htmlspecialchars($_POST['media_type']); ?>">
                    <input type="hidden" name="format" value="<?php echo htmlspecialchars($_POST['format']); ?>">
                    <input type="hidden" name="quality" value="<?php echo htmlspecialchars($_POST['quality'] ?? 'best'); ?>">
                    <input type="hidden" name="confirm_download" value="1">
                    
                    <div class="flex-buttons">
                        <button type="submit" class="btn" id="downloadBtn">
                            <i class="fas fa-download"></i>
                            Télécharger
                        </button>
                        <a href="?" class="btn btn-secondary">
                            <i class="fas fa-arrow-left"></i>
                            Retour
                        </a>
                    </div>
                </form>
            </div>
            <?php endif; ?>
            
            <?php if (!empty($download_info)): ?>
            <div class="download-result">
                <h3 style="color: #166534; margin-bottom: 1rem;">
                    <i class="fas fa-check-circle"></i>
                    Téléchargement terminé !
                </h3>
                
                <div class="result-info">
                    <div class="info-item">
                        <span class="info-label">Fichier</span>
                        <span class="info-value"><?php echo htmlspecialchars($download_info['file_name']); ?></span>
                    </div>
                    
                    <div class="info-item">
                        <span class="info-label">Taille</span>
                        <span class="info-value"><?php echo format_size($download_info['file_size']); ?></span>
                    </div>
                    
                    <div class="info-item">
                        <span class="info-label">Temps</span>
                        <span class="info-value"><?php echo $download_info['download_time']; ?> sec</span>
                    </div>
                </div>
                
                <div style="text-align: center; margin-top: 1.5rem;">
                    <a href="<?php echo htmlspecialchars($download_info['file_path']); ?>" download class="btn btn-full">
                        <i class="fas fa-cloud-download-alt"></i>
                        Télécharger le fichier
                    </a>
                </div>
            </div>
            <?php endif; ?>
        </div>
    </div>
    
    <div class="loading-overlay" id="loadingOverlay">
        <div class="loading-content">
            <div class="spinner"></div>
            <h3>Téléchargement en cours...</h3>
            <p>Ne fermez pas cette page</p>
        </div>
    </div>

    <script>
        function toggleOptions() {
            const mediaType = document.getElementById('media_type').value;
            const formatSelect = document.getElementById('format');
            const qualitySelect = document.getElementById('quality');
            
            if (mediaType === 'audio') {
                formatSelect.style.display = 'none';
                qualitySelect.style.display = 'block';
            } else {
                formatSelect.style.display = 'block';
                qualitySelect.style.display = 'none';
            }
        }
        
        document.getElementById('media_type')?.addEventListener('change', toggleOptions);
        
        document.getElementById('searchForm')?.addEventListener('submit', function() {
            document.getElementById('loadingOverlay').style.display = 'flex';
        });
        
        document.getElementById('downloadForm')?.addEventListener('submit', function() {
            document.getElementById('loadingOverlay').style.display = 'flex';
        });
        
        document.addEventListener('DOMContentLoaded', toggleOptions);
    </script>
</body>
</html>