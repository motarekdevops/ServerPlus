<?php

namespace Database\Seeders;

use App\Models\ResourceTemplate;
use Illuminate\Database\Seeder;

class ResourceTemplateSeeder extends Seeder
{
    public function run(): void
    {
        ResourceTemplate::updateOrCreate(
            ['name' => 'Simple Docker Container'],
            [
                'type' => 'docker',
                'description' => 'Run a single container from any image, with optional ports and environment variables.',
                'content' => "IMAGE={{image}}\nNAME={{container_name}}\nPORTS={{ports}}\nENV={{env}}",
                'variables' => [
                    ['key' => 'container_name', 'label' => 'Container name', 'type' => 'text', 'required' => true, 'placeholder' => 'my-app'],
                    ['key' => 'image', 'label' => 'Image', 'type' => 'text', 'required' => true, 'placeholder' => 'nginx:latest'],
                    ['key' => 'ports', 'label' => 'Port mappings', 'type' => 'text', 'required' => false, 'placeholder' => '8080:80, 8443:443'],
                    ['key' => 'env', 'label' => 'Environment variables', 'type' => 'textarea', 'required' => false, 'placeholder' => "KEY=value\nANOTHER_KEY=value"],
                ],
                'is_active' => true,
            ]
        );

        ResourceTemplate::updateOrCreate(
            ['name' => 'Docker Compose Stack (App + DB)'],
            [
                'type' => 'compose',
                'description' => 'A two-service stack: your app container plus a database (MySQL or Postgres), wired together on a shared network.',
                'content' => <<<'YAML'
version: '3.8'
services:
  app:
    image: {{app_image}}
    container_name: {{app_name}}
    ports:
      - "{{app_port}}:{{app_internal_port}}"
    environment:
      - DB_HOST=db
      - DB_USER={{db_user}}
      - DB_PASSWORD={{db_password}}
      - DB_NAME={{db_name}}
    depends_on:
      - db
    restart: unless-stopped

  db:
    image: {{db_image}}
    container_name: {{app_name}}-db
    environment:
      - MYSQL_ROOT_PASSWORD={{db_password}}
      - MYSQL_DATABASE={{db_name}}
      - MYSQL_USER={{db_user}}
      - MYSQL_PASSWORD={{db_password}}
    volumes:
      - {{app_name}}_db_data:/var/lib/mysql
    restart: unless-stopped

volumes:
  {{app_name}}_db_data:
YAML,
                'variables' => [
                    ['key' => 'app_name', 'label' => 'Stack name', 'type' => 'text', 'required' => true, 'placeholder' => 'my-stack'],
                    ['key' => 'app_image', 'label' => 'App image', 'type' => 'text', 'required' => true, 'placeholder' => 'myorg/myapp:latest'],
                    ['key' => 'app_port', 'label' => 'Host port', 'type' => 'text', 'required' => true, 'placeholder' => '8080'],
                    ['key' => 'app_internal_port', 'label' => 'Container port', 'type' => 'text', 'required' => true, 'placeholder' => '3000'],
                    ['key' => 'db_image', 'label' => 'Database image', 'type' => 'text', 'required' => true, 'placeholder' => 'mysql:8'],
                    ['key' => 'db_name', 'label' => 'Database name', 'type' => 'text', 'required' => true, 'placeholder' => 'app_db'],
                    ['key' => 'db_user', 'label' => 'Database user', 'type' => 'text', 'required' => true, 'placeholder' => 'app_user'],
                    ['key' => 'db_password', 'label' => 'Database password', 'type' => 'text', 'required' => true, 'placeholder' => ''],
                ],
                'is_active' => true,
            ]
        );

        ResourceTemplate::updateOrCreate(
            ['name' => 'Kubernetes Deployment + Service'],
            [
                'type' => 'k8s-deployment',
                'description' => 'A standard Deployment with a matching Service to expose it, ready to kubectl apply.',
                'content' => <<<'YAML'
apiVersion: apps/v1
kind: Deployment
metadata:
  name: {{app_name}}
  namespace: {{namespace}}
spec:
  replicas: {{replicas}}
  selector:
    matchLabels:
      app: {{app_name}}
  template:
    metadata:
      labels:
        app: {{app_name}}
    spec:
      containers:
        - name: {{app_name}}
          image: {{image}}
          ports:
            - containerPort: {{container_port}}
---
apiVersion: v1
kind: Service
metadata:
  name: {{app_name}}-service
  namespace: {{namespace}}
spec:
  type: {{service_type}}
  selector:
    app: {{app_name}}
  ports:
    - port: {{service_port}}
      targetPort: {{container_port}}
YAML,
                'variables' => [
                    ['key' => 'app_name', 'label' => 'App name', 'type' => 'text', 'required' => true, 'placeholder' => 'my-app'],
                    ['key' => 'namespace', 'label' => 'Namespace', 'type' => 'text', 'required' => true, 'placeholder' => 'default'],
                    ['key' => 'image', 'label' => 'Image', 'type' => 'text', 'required' => true, 'placeholder' => 'nginx:latest'],
                    ['key' => 'replicas', 'label' => 'Replicas', 'type' => 'text', 'required' => true, 'placeholder' => '2'],
                    ['key' => 'container_port', 'label' => 'Container port', 'type' => 'text', 'required' => true, 'placeholder' => '80'],
                    ['key' => 'service_port', 'label' => 'Service port', 'type' => 'text', 'required' => true, 'placeholder' => '80'],
                    ['key' => 'service_type', 'label' => 'Service type', 'type' => 'select', 'options' => ['ClusterIP', 'NodePort', 'LoadBalancer'], 'required' => true],
                ],
                'is_active' => true,
            ]
        );

        ResourceTemplate::updateOrCreate(
            ['name' => 'Dockerfile Structure'],
            [
                'type' => 'dockerfile',
                'description' => 'A ready-to-edit Dockerfile skeleton (FROM/WORKDIR/COPY/RUN/CMD) that gets built into an image on the target server.',
                'content' => <<<'DOCKERFILE'
# image_tag: {{image_tag}}
FROM {{base_image}}

WORKDIR {{workdir}}

COPY {{copy_source}} {{copy_dest}}

RUN {{run_command}}

EXPOSE {{expose_port}}

CMD [{{cmd}}]
DOCKERFILE,
                'variables' => [
                    ['key' => 'image_tag', 'label' => 'Image tag (name:tag)', 'type' => 'text', 'required' => true, 'placeholder' => 'my-app:latest'],
                    ['key' => 'base_image', 'label' => 'Base image', 'type' => 'text', 'required' => true, 'placeholder' => 'node:20-alpine'],
                    ['key' => 'workdir', 'label' => 'Working directory', 'type' => 'text', 'required' => true, 'placeholder' => '/app'],
                    ['key' => 'copy_source', 'label' => 'Copy source', 'type' => 'text', 'required' => true, 'placeholder' => '.'],
                    ['key' => 'copy_dest', 'label' => 'Copy destination', 'type' => 'text', 'required' => true, 'placeholder' => '.'],
                    ['key' => 'run_command', 'label' => 'Build command', 'type' => 'text', 'required' => true, 'placeholder' => 'npm install'],
                    ['key' => 'expose_port', 'label' => 'Exposed port', 'type' => 'text', 'required' => true, 'placeholder' => '3000'],
                    ['key' => 'cmd', 'label' => 'CMD arguments', 'type' => 'text', 'required' => true, 'placeholder' => '"npm", "start"'],
                ],
                'is_active' => true,
            ]
        );

        $commands = [
            ['docker-command', 'Docker: List containers', 'docker ps -a'],
            ['docker-command', 'Docker: Images', 'docker images'],
            ['docker-command', 'Docker: Pull image', 'docker pull nginx:latest'],
            ['docker-command', 'Docker: Container logs', 'docker logs --tail 100 my-app'],
            ['docker-command', 'Docker: Restart container', 'docker restart my-app'],
            ['docker-command', 'Docker: Resource usage', 'docker stats --no-stream'],
            ['docker-command', 'Docker: Inspect state', 'docker inspect --type container my-app'],
            ['docker-command', 'Docker: Disk usage', 'docker system df'],
            ['docker-command', 'Docker: Volumes and networks', "docker volume ls\ndocker network ls"],
            ['docker-command', 'Docker: Compose projects', 'docker compose ls'],
            ['docker-command', 'Docker: Remove dangling images', 'docker image prune -f'],
            ['k8s-command', 'K8s: Get all', 'kubectl get all -A'],
            ['k8s-command', 'K8s: Nodes', 'kubectl get nodes -o wide'],
            ['k8s-command', 'K8s: Describe pod', 'kubectl describe pod my-pod -n default'],
            ['k8s-command', 'K8s: Pod logs', 'kubectl logs my-pod -n default --tail=100'],
            ['k8s-command', 'K8s: Events', 'kubectl get events -A --sort-by=.lastTimestamp'],
            ['k8s-command', 'K8s: Scale deployment', 'kubectl scale deployment my-app --replicas=3 -n default'],
            ['k8s-command', 'K8s: Restart deployment', 'kubectl rollout restart deployment my-app -n default'],
            ['k8s-command', 'K8s: Rollout status', 'kubectl rollout status deployment my-app -n default --timeout=120s'],
            ['k8s-command', 'K8s: Rollback', 'kubectl rollout undo deployment my-app -n default'],
            ['k8s-command', 'K8s: Set image', 'kubectl set image deployment/my-app my-app=nginx:latest -n default'],
            ['k8s-command', 'K8s: Top pods', 'kubectl top pods -A'],
            ['k8s-command', 'K8s: Services and ingress', 'kubectl get svc,ingress -A'],
        ];

        foreach ($commands as [$type, $name, $content]) {
            ResourceTemplate::updateOrCreate(
                ['name' => $name],
                ['type' => $type, 'description' => strtok($content, "\n"), 'content' => $content, 'variables' => [], 'is_active' => true],
            );
        }
    }
}
