# AWS Infrastructure

## Overview

The Hospital Management System is deployed on AWS using
a two-tier architecture. The application and database
are hosted separately to improve security and management.

## AWS Region

Mumbai (ap-south-1)

## Virtual Private Cloud

- VPC name: HMS-VPC
- CIDR block: 10.20.0.0/16
- Original design: Three Availability Zones
- Original subnets: Three public and three private
- Internet Gateway: HMS-IGW

The public subnet provides internet connectivity for
the application server. Private subnets are used for
the database subnet group.

## Amazon EC2

- Instance name: HMS-Web-Server
- Instance type: t3.micro
- Operating system: Ubuntu 26.04 LTS
- Web server: Apache2
- Backend: PHP 8.5
- Application path: /var/www/hms

EC2 hosts the hospital management application and
handles incoming web requests.

## Amazon RDS

- Database identifier: hms-mysql-db
- Database engine: MySQL 8.4
- Instance class: db.t3.micro
- Storage: 20 GiB
- Deployment: Single-AZ
- Public accessibility: Disabled
- Database port: 3306
- Database name: hospital_db

The database is hosted separately from the application
server and accessed using a dedicated database user.

## Network Connectivity

Users access the application through the public EC2
instance. EC2 communicates with RDS using private
network connectivity within the same VPC.

The database connection uses TLS encryption.

A NAT Gateway is not required for communication
between EC2 and RDS within the same VPC.

## Security Groups

### HMS-Web-SG

- SSH: TCP 22 from authorized sources
- HTTP: TCP 80 for application access

### HMS-Database-SG

- MySQL: TCP 3306
- Source: HMS-Web-SG

The database does not accept direct public connections.

## Route Tables

The public route table provides internet access through
the Internet Gateway.

Private database subnets use the VPC local route for
communication with the application server.

## Cost Optimization

- Small EC2 and RDS instance types
- Single-AZ database deployment
- Limited storage allocation
- Free Tier and AWS credit planning
- Review and removal of unnecessary resources

## Limitations

This is a learning and demonstration environment.
HTTPS and further security testing are required before
production use.

The original subnet design and final resource inventory
must be reconciled after infrastructure cleanup.

## Author

Harikrishnan S

Copyright (c) 2026 Harikrishnan S.
All rights reserved.
