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

        ResourceTemplate::updateOrCreate(
            ['name' => 'Terraform - AWS EC2 Instance'],
            [
                'type' => 'terraform',
                'description' => 'A basic Terraform configuration for provisioning an AWS EC2 instance. Downloads as main.tf — not executed automatically.',
                'content' => <<<'TERRAFORM'
provider "aws" {
  region = "{{aws_region}}"
}

resource "aws_instance" "{{resource_name}}" {
  ami           = "{{ami_id}}"
  instance_type = "{{instance_type}}"

  tags = {
    Name = "{{tag_name}}"
  }
}
TERRAFORM,
                'variables' => [
                    ['key' => 'resource_name', 'label' => 'Resource name', 'type' => 'text', 'required' => true, 'placeholder' => 'app_server'],
                    ['key' => 'aws_region', 'label' => 'AWS region', 'type' => 'text', 'required' => true, 'placeholder' => 'us-east-1'],
                    ['key' => 'ami_id', 'label' => 'AMI ID', 'type' => 'text', 'required' => true, 'placeholder' => 'ami-0abcdef1234567890'],
                    ['key' => 'instance_type', 'label' => 'Instance type', 'type' => 'text', 'required' => true, 'placeholder' => 't3.micro'],
                    ['key' => 'tag_name', 'label' => 'Name tag', 'type' => 'text', 'required' => true, 'placeholder' => 'my-app-server'],
                ],
                'is_active' => true,
            ]
        );

        ResourceTemplate::updateOrCreate(
            ['name' => 'Terraform - AWS S3 Bucket'],
            [
                'type' => 'terraform',
                'description' => 'A basic S3 bucket with versioning and public-access block enabled by default.',
                'content' => <<<'TERRAFORM'
provider "aws" {
  region = "{{aws_region}}"
}

resource "aws_s3_bucket" "{{resource_name}}" {
  bucket = "{{bucket_name}}"

  tags = {
    Name = "{{tag_name}}"
  }
}

resource "aws_s3_bucket_versioning" "{{resource_name}}_versioning" {
  bucket = aws_s3_bucket.{{resource_name}}.id

  versioning_configuration {
    status = "Enabled"
  }
}

resource "aws_s3_bucket_public_access_block" "{{resource_name}}_block" {
  bucket = aws_s3_bucket.{{resource_name}}.id

  block_public_acls       = true
  block_public_policy     = true
  ignore_public_acls      = true
  restrict_public_buckets = true
}
TERRAFORM,
                'variables' => [
                    ['key' => 'resource_name', 'label' => 'Resource name', 'type' => 'text', 'required' => true, 'placeholder' => 'app_bucket'],
                    ['key' => 'aws_region', 'label' => 'AWS region', 'type' => 'text', 'required' => true, 'placeholder' => 'us-east-1'],
                    ['key' => 'bucket_name', 'label' => 'Bucket name (globally unique)', 'type' => 'text', 'required' => true, 'placeholder' => 'my-app-bucket-2026'],
                    ['key' => 'tag_name', 'label' => 'Name tag', 'type' => 'text', 'required' => true, 'placeholder' => 'my-app-bucket'],
                ],
                'is_active' => true,
            ]
        );

        ResourceTemplate::updateOrCreate(
            ['name' => 'Terraform - AWS VPC'],
            [
                'type' => 'terraform',
                'description' => 'A VPC with one public subnet, an internet gateway, and a route table.',
                'content' => <<<'TERRAFORM'
provider "aws" {
  region = "{{aws_region}}"
}

resource "aws_vpc" "{{resource_name}}" {
  cidr_block           = "{{vpc_cidr}}"
  enable_dns_support   = true
  enable_dns_hostnames = true

  tags = {
    Name = "{{tag_name}}"
  }
}

resource "aws_subnet" "{{resource_name}}_public" {
  vpc_id                  = aws_vpc.{{resource_name}}.id
  cidr_block               = "{{subnet_cidr}}"
  map_public_ip_on_launch  = true
  availability_zone        = "{{availability_zone}}"

  tags = {
    Name = "{{tag_name}}-public"
  }
}

resource "aws_internet_gateway" "{{resource_name}}_igw" {
  vpc_id = aws_vpc.{{resource_name}}.id

  tags = {
    Name = "{{tag_name}}-igw"
  }
}

resource "aws_route_table" "{{resource_name}}_rt" {
  vpc_id = aws_vpc.{{resource_name}}.id

  route {
    cidr_block = "0.0.0.0/0"
    gateway_id = aws_internet_gateway.{{resource_name}}_igw.id
  }

  tags = {
    Name = "{{tag_name}}-rt"
  }
}

resource "aws_route_table_association" "{{resource_name}}_rta" {
  subnet_id      = aws_subnet.{{resource_name}}_public.id
  route_table_id = aws_route_table.{{resource_name}}_rt.id
}
TERRAFORM,
                'variables' => [
                    ['key' => 'resource_name', 'label' => 'Resource name', 'type' => 'text', 'required' => true, 'placeholder' => 'app_vpc'],
                    ['key' => 'aws_region', 'label' => 'AWS region', 'type' => 'text', 'required' => true, 'placeholder' => 'us-east-1'],
                    ['key' => 'vpc_cidr', 'label' => 'VPC CIDR block', 'type' => 'text', 'required' => true, 'placeholder' => '10.0.0.0/16'],
                    ['key' => 'subnet_cidr', 'label' => 'Public subnet CIDR', 'type' => 'text', 'required' => true, 'placeholder' => '10.0.1.0/24'],
                    ['key' => 'availability_zone', 'label' => 'Availability zone', 'type' => 'text', 'required' => true, 'placeholder' => 'us-east-1a'],
                    ['key' => 'tag_name', 'label' => 'Name tag', 'type' => 'text', 'required' => true, 'placeholder' => 'my-app-vpc'],
                ],
                'is_active' => true,
            ]
        );

        ResourceTemplate::updateOrCreate(
            ['name' => 'Terraform - AWS WorkMail Organization'],
            [
                'type' => 'terraform',
                'description' => 'A WorkMail organization backed by a Route53-managed domain.',
                'content' => <<<'TERRAFORM'
provider "aws" {
  region = "{{aws_region}}"
}

resource "aws_workmail_organization" "{{resource_name}}" {
  alias = "{{organization_alias}}"
}
TERRAFORM,
                'variables' => [
                    ['key' => 'resource_name', 'label' => 'Resource name', 'type' => 'text', 'required' => true, 'placeholder' => 'app_workmail'],
                    ['key' => 'aws_region', 'label' => 'AWS region', 'type' => 'text', 'required' => true, 'placeholder' => 'us-east-1'],
                    ['key' => 'organization_alias', 'label' => 'Organization alias', 'type' => 'text', 'required' => true, 'placeholder' => 'my-company-mail'],
                ],
                'is_active' => true,
            ]
        );

        ResourceTemplate::updateOrCreate(
            ['name' => 'Terraform - AWS SES Domain Identity'],
            [
                'type' => 'terraform',
                'description' => 'Verifies a domain with SES for sending transactional/marketing email.',
                'content' => <<<'TERRAFORM'
provider "aws" {
  region = "{{aws_region}}"
}

resource "aws_ses_domain_identity" "{{resource_name}}" {
  domain = "{{domain_name}}"
}

resource "aws_ses_domain_dkim" "{{resource_name}}_dkim" {
  domain = aws_ses_domain_identity.{{resource_name}}.domain
}
TERRAFORM,
                'variables' => [
                    ['key' => 'resource_name', 'label' => 'Resource name', 'type' => 'text', 'required' => true, 'placeholder' => 'app_ses'],
                    ['key' => 'aws_region', 'label' => 'AWS region', 'type' => 'text', 'required' => true, 'placeholder' => 'us-east-1'],
                    ['key' => 'domain_name', 'label' => 'Domain to verify', 'type' => 'text', 'required' => true, 'placeholder' => 'mail.example.com'],
                ],
                'is_active' => true,
            ]
        );

        ResourceTemplate::updateOrCreate(
            ['name' => 'Terraform - AWS SNS Topic'],
            [
                'type' => 'terraform',
                'description' => 'An SNS topic with an optional email subscription, useful for alerts/notifications.',
                'content' => <<<'TERRAFORM'
provider "aws" {
  region = "{{aws_region}}"
}

resource "aws_sns_topic" "{{resource_name}}" {
  name = "{{topic_name}}"
}

resource "aws_sns_topic_subscription" "{{resource_name}}_email" {
  topic_arn = aws_sns_topic.{{resource_name}}.arn
  protocol  = "email"
  endpoint  = "{{notification_email}}"
}
TERRAFORM,
                'variables' => [
                    ['key' => 'resource_name', 'label' => 'Resource name', 'type' => 'text', 'required' => true, 'placeholder' => 'app_alerts'],
                    ['key' => 'aws_region', 'label' => 'AWS region', 'type' => 'text', 'required' => true, 'placeholder' => 'us-east-1'],
                    ['key' => 'topic_name', 'label' => 'Topic name', 'type' => 'text', 'required' => true, 'placeholder' => 'app-alerts'],
                    ['key' => 'notification_email', 'label' => 'Notification email', 'type' => 'text', 'required' => true, 'placeholder' => 'ops@example.com'],
                ],
                'is_active' => true,
            ]
        );
    }
}