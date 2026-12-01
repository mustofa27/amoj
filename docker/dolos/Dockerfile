FROM node:22-alpine

# Tree-sitter native bindings build dependencies
RUN apk add --no-cache python3 make g++

WORKDIR /opt/dolos
RUN npm install -g @dodona/dolos
COPY server.mjs /opt/dolos/server.mjs

WORKDIR /data/plagiarism
EXPOSE 3005
CMD ["node", "/opt/dolos/server.mjs"]
