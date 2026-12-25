FROM php:8.2.35-fpm-bookworm

# Use a better shell syntax
SHELL ["/bin/bash", "-o", "pipefail", "-c"]

# Set environment variables
ENV COMPOSER_ALLOW_SUPERUSER=1 \
  COMPOSER_HOME=/composer

# Copy Composer from the Composer image
COPY --from=composer:2.2 /usr/bin/composer /usr/bin/composer

# Install required packages and PHP extensions
RUN apt-get update && \
  apt-get install -y \
  git \
  unzip \
  libzip-dev \
  libicu-dev \
  libonig-dev \
  libpng-dev \
  supervisor && \
  docker-php-ext-install -j$(nproc) \
  gd \
  intl \
  pdo_mysql \
  zip \
  bcmath && \
  apt-get clean && \
  rm -rf /var/lib/apt/lists/*

# Copy configuration files
COPY ./docker/php/php.ini /usr/local/etc/php/php.ini
COPY ./docker/php/supervisor.conf /etc/supervisor/conf.d/supervisor.conf

# Set the working directory
WORKDIR /workspace

RUN chown -R www-data:www-data /workspace

# Ensure supervisord can read the configuration file
RUN mkdir -p /var/log/supervisor && \
    touch /var/log/supervisor/supervisord.log && \
    chmod 644 /etc/supervisor/conf.d/supervisor.conf

# Start supervisord
CMD ["/usr/bin/supervisord", "-c", "/etc/supervisor/conf.d/supervisor.conf", "-n"]

# The Android project targets Android SDK 37.
RUN apt-get update && apt-get install -y --no-install-recommends openjdk-17-jdk-headless wget && \
    rm -rf /var/lib/apt/lists/*
ENV ANDROID_HOME=/opt/android-sdk
ENV PATH="${ANDROID_HOME}/cmdline-tools/latest/bin:${ANDROID_HOME}/platform-tools:${PATH}"
RUN mkdir -p /opt/android-sdk/cmdline-tools && \
    wget -q https://dl.google.com/android/repository/commandlinetools-linux-11076708_latest.zip -O /tmp/android-tools.zip && \
    unzip -q /tmp/android-tools.zip -d /opt/android-sdk/cmdline-tools && \
    mv /opt/android-sdk/cmdline-tools/cmdline-tools /opt/android-sdk/cmdline-tools/latest && \
    rm /tmp/android-tools.zip && \
    (yes || true) | sdkmanager --licenses >/dev/null && \
    sdkmanager 'platforms;android-37.0' 'build-tools;36.0.0' 'build-tools;37.0.0' 'platform-tools'
RUN mkdir -p /var/cache/android-gradle && chown www-data:www-data /var/cache/android-gradle
ENV HOME=/var/cache/android-gradle \
    GRADLE_USER_HOME=/var/cache/android-gradle/gradle \
    ANDROID_USER_HOME=/var/cache/android-gradle/android \
    JAVA_TOOL_OPTIONS="-Duser.home=/var/cache/android-gradle -Dfile.encoding=UTF-8" \
    ANDROID_BUILD_SOURCE=/android-source
