// Pipeline 1: construirea și testarea proiectului PHP pe agentul SSH
pipeline {
    agent {
        label 'php-agent'
    }

    options {
        skipDefaultCheckout(true)   // clonarea o facem explicit, în etapa de mai jos
        timestamps()
    }

    stages {
        stage('Clone repository') {
            steps {
                echo 'Cloning the repository with the PHP project...'
                checkout scm
            }
        }

        stage('Install dependencies') {
            steps {
                dir('lab05/php-app') {
                    sh 'php -v'
                    sh 'composer --version'
                    sh 'composer install --no-interaction --prefer-dist'
                }
            }
        }

        stage('Run unit tests') {
            steps {
                dir('lab05/php-app') {
                    sh 'mkdir -p build'
                    sh 'vendor/bin/phpunit --log-junit build/junit.xml --testdox-text build/testdox.txt'
                }
            }
        }

        stage('Report test results') {
            steps {
                junit 'lab05/php-app/build/junit.xml'
                archiveArtifacts artifacts: 'lab05/php-app/build/*', fingerprint: true
                sh 'cat lab05/php-app/build/testdox.txt'
            }
        }
    }

    post {
        failure {
            // dacă testele au picat, raportul tot se publică
            junit allowEmptyResults: true, testResults: 'lab05/php-app/build/junit.xml'
            echo 'Errors detected in the pipeline.'
        }
        success {
            echo 'Build and tests completed successfully!'
        }
    }
}
