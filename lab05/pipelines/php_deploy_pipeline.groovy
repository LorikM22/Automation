// Pipeline 3: deploy-ul proiectului PHP pe serverul de test (prin Ansible)
pipeline {
    agent {
        label 'ansible-agent'
    }

    options {
        skipDefaultCheckout(true)
        timestamps()
    }

    environment {
        ANSIBLE_HOST_KEY_CHECKING = 'False'
    }

    stages {
        stage('Clone repository') {
            steps {
                echo 'Cloning the repository with the PHP project...'
                checkout scm
            }
        }

        stage('Copy files to test server') {
            steps {
                dir('lab05') {
                    sh 'ansible-playbook -i ansible/hosts.ini ansible/deploy_php_app.yml'
                }
            }
        }

        stage('Verify deployment') {
            steps {
                sh 'curl -fsS http://test-server/ | grep -o "<title>.*</title>"'
                sh 'curl -fsS http://test-server/version.txt'
            }
        }
    }

    post {
        success {
            echo 'PHP project deployed: open http://localhost:8081 in the browser.'
        }
        failure {
            echo 'Deployment failed.'
        }
    }
}
