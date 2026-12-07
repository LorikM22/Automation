// Pipeline 2: configurarea serverului de test cu Ansible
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
                echo 'Cloning the repository with the Ansible playbook...'
                checkout scm
            }
        }

        stage('Check connection') {
            steps {
                dir('lab05') {
                    sh 'ansible --version'
                    sh 'ansible -i ansible/hosts.ini test_servers -m ping'
                }
            }
        }

        stage('Run Ansible playbook') {
            steps {
                dir('lab05') {
                    sh 'ansible-playbook -i ansible/hosts.ini ansible/setup_test_server.yml'
                }
            }
        }
    }

    post {
        success {
            echo 'Test server configured: http://localhost:8081'
        }
        failure {
            echo 'Ansible playbook failed.'
        }
    }
}
