 FROM php:8.2-cli

# Installation des dépendances système
RUN apt-get update && apt-get install -y \
    python3 \
    python3-pip \
    ffmpeg \
    wget \
    curl \
    && rm -rf /var/lib/apt/lists/*

# Installation de yt-dlp
RUN pip3 install yt-dlp

# Création des dossiers
WORKDIR /app
RUN mkdir -p downloads temp

# Copie des fichiers
COPY . .

# Permissions
RUN chmod 755 downloads temp
RUN chmod +x /usr/local/bin/yt-dlp

# Port d'exposition
EXPOSE $PORT

# Commande de démarrage
CMD php -S 0.0.0.0:$PORT