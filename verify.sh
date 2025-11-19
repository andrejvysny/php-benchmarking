#!/bin/bash

# Verification script for PHP Benchmarking Framework
# This script checks that all components are properly set up

set -e

RED='\033[0;31m'
GREEN='\033[0;32m'
YELLOW='\033[1;33m'
BLUE='\033[0;34m'
NC='\033[0m'

echo -e "${BLUE}=== PHP Benchmarking Framework Verification ===${NC}\n"

# Check Docker
echo -e "${YELLOW}Checking Docker...${NC}"
if command -v docker &> /dev/null; then
    DOCKER_VERSION=$(docker --version)
    echo -e "${GREEN}✓ Docker found: ${DOCKER_VERSION}${NC}"
else
    echo -e "${RED}✗ Docker not found. Please install Docker.${NC}"
    exit 1
fi

# Check Docker Compose
echo -e "${YELLOW}Checking Docker Compose...${NC}"
if docker compose version &> /dev/null; then
    COMPOSE_VERSION=$(docker compose version)
    echo -e "${GREEN}✓ Docker Compose found: ${COMPOSE_VERSION}${NC}"
else
    echo -e "${RED}✗ Docker Compose not found. Please install Docker Compose.${NC}"
    exit 1
fi

# Check project structure
echo -e "\n${YELLOW}Checking project structure...${NC}"

REQUIRED_DIRS=(
    "src/App"
    "public"
    "config"
    "docker"
    "benchmarks/scenarios"
    "benchmarks/scripts"
)

for dir in "${REQUIRED_DIRS[@]}"; do
    if [ -d "$dir" ]; then
        echo -e "${GREEN}✓ Directory exists: ${dir}${NC}"
    else
        echo -e "${RED}✗ Missing directory: ${dir}${NC}"
        exit 1
    fi
done

# Check key files
echo -e "\n${YELLOW}Checking key files...${NC}"

REQUIRED_FILES=(
    "composer.json"
    "docker-compose.yml"
    "Makefile"
    "src/App/Kernel.php"
    "src/App/Controller/BenchmarkController.php"
    "docker/Dockerfile.frankenphp"
    "docker/Dockerfile.phpfpm-nginx"
    "docker/Dockerfile.roadrunner"
)

for file in "${REQUIRED_FILES[@]}"; do
    if [ -f "$file" ]; then
        echo -e "${GREEN}✓ File exists: ${file}${NC}"
    else
        echo -e "${RED}✗ Missing file: ${file}${NC}"
        exit 1
    fi
done

# Check if vendor exists
echo -e "\n${YELLOW}Checking dependencies...${NC}"
if [ -d "vendor" ]; then
    echo -e "${GREEN}✓ Vendor directory exists (dependencies installed)${NC}"
else
    echo -e "${YELLOW}⚠ Vendor directory not found. Run 'make install' to install dependencies.${NC}"
fi

# Check if Docker images exist
echo -e "\n${YELLOW}Checking Docker images...${NC}"
IMAGES=("php-bench-frankenphp" "php-bench-phpfpm-nginx" "php-bench-roadrunner")
MISSING_IMAGES=0

for image in "${IMAGES[@]}"; do
    if docker images | grep -q "$image"; then
        echo -e "${GREEN}✓ Image exists: ${image}${NC}"
    else
        echo -e "${YELLOW}⚠ Image not found: ${image}${NC}"
        ((MISSING_IMAGES++))
    fi
done

if [ $MISSING_IMAGES -gt 0 ]; then
    echo -e "${YELLOW}Run 'make build' to build missing images.${NC}"
fi

# Check if services are running
echo -e "\n${YELLOW}Checking running services...${NC}"
RUNNING_SERVICES=$(docker compose ps --services --filter "status=running" 2>/dev/null || echo "")

if [ -n "$RUNNING_SERVICES" ]; then
    echo -e "${GREEN}Running services:${NC}"
    echo "$RUNNING_SERVICES" | while read service; do
        echo -e "  ${GREEN}✓ ${service}${NC}"
    done
else
    echo -e "${YELLOW}⚠ No services running. Run 'make up' to start services.${NC}"
fi

# Summary
echo -e "\n${BLUE}=== Verification Summary ===${NC}"
echo -e "${GREEN}✓ Project structure is valid${NC}"
echo -e "${GREEN}✓ All required files present${NC}"

if [ ! -d "vendor" ]; then
    echo -e "\n${YELLOW}Next steps:${NC}"
    echo -e "  1. Run: ${BLUE}make install${NC} (install PHP dependencies)"
fi

if [ $MISSING_IMAGES -gt 0 ]; then
    echo -e "  2. Run: ${BLUE}make build${NC} (build Docker images)"
fi

if [ -z "$RUNNING_SERVICES" ]; then
    echo -e "  3. Run: ${BLUE}make up${NC} (start services)"
fi

echo -e "  4. Run: ${BLUE}make bench${NC} (run benchmarks)"
echo -e "\n${GREEN}See QUICKSTART.md for detailed instructions.${NC}\n"
