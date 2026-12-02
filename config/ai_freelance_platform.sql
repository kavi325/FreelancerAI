CREATE DATABASE IF NOT EXISTS ai_freelance_platform
    CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;

USE ai_freelance_platform;

CREATE TABLE IF NOT EXISTS `USER` (
    user_id INT NOT NULL AUTO_INCREMENT,
    full_name VARCHAR(100) NOT NULL,
    email VARCHAR(255) NOT NULL,
    password_hash VARCHAR(255) NOT NULL,
    account_status VARCHAR(20) NOT NULL DEFAULT 'active',
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (user_id),
    UNIQUE KEY uq_user_email (email),
    CONSTRAINT chk_user_account_status CHECK (account_status IN ('active', 'suspended', 'closed'))
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS USER_PHONE (
    user_id INT NOT NULL,
    phone_number VARCHAR(20) NOT NULL,
    PRIMARY KEY (user_id, phone_number),
    CONSTRAINT fk_user_phone_user FOREIGN KEY (user_id) REFERENCES `USER` (user_id)
        ON UPDATE CASCADE ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS FREELANCER (
    user_id INT NOT NULL,
    professional_title VARCHAR(150) NOT NULL,
    biography TEXT NULL,
    experience_years DECIMAL(4,1) NOT NULL,
    hourly_rate DECIMAL(10,2) NOT NULL,
    country VARCHAR(100) NOT NULL,
    availability_status VARCHAR(30) NOT NULL,
    PRIMARY KEY (user_id),
    CONSTRAINT fk_freelancer_user FOREIGN KEY (user_id) REFERENCES `USER` (user_id)
        ON UPDATE CASCADE ON DELETE CASCADE,
    CONSTRAINT chk_freelancer_experience CHECK (experience_years >= 0),
    CONSTRAINT chk_freelancer_rate CHECK (hourly_rate >= 0),
    CONSTRAINT chk_freelancer_availability CHECK (availability_status IN ('available', 'busy', 'unavailable'))
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS MANAGEMENT (
    user_id INT NOT NULL,
    department VARCHAR(100) NOT NULL,
    designation VARCHAR(100) NOT NULL,
    PRIMARY KEY (user_id),
    CONSTRAINT fk_management_user FOREIGN KEY (user_id) REFERENCES `USER` (user_id)
        ON UPDATE CASCADE ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS ADMINISTRATION (
    user_id INT NOT NULL,
    admin_level VARCHAR(50) NOT NULL,
    department VARCHAR(100) NOT NULL,
    assigned_date DATE NOT NULL,
    PRIMARY KEY (user_id),
    CONSTRAINT fk_administration_user FOREIGN KEY (user_id) REFERENCES `USER` (user_id)
        ON UPDATE CASCADE ON DELETE CASCADE,
    CONSTRAINT chk_administration_level CHECK (admin_level IN ('super_admin', 'moderator', 'support'))
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS CLIENT (
    user_id INT NOT NULL,
    organization_name VARCHAR(150) NULL,
    client_type VARCHAR(30) NOT NULL,
    organization_type VARCHAR(100) NULL,
    business_description TEXT NULL,
    country VARCHAR(100) NOT NULL,
    PRIMARY KEY (user_id),
    CONSTRAINT fk_client_user FOREIGN KEY (user_id) REFERENCES `USER` (user_id)
        ON UPDATE CASCADE ON DELETE CASCADE,
    CONSTRAINT chk_client_type CHECK (client_type IN ('individual', 'organization')),
    CONSTRAINT chk_client_organization_name CHECK (client_type = 'individual' OR organization_name IS NOT NULL)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS AI_SKILL (
    skill_id INT NOT NULL AUTO_INCREMENT,
    skill_name VARCHAR(100) NOT NULL,
    skill_description TEXT NULL,
    PRIMARY KEY (skill_id),
    UNIQUE KEY uq_ai_skill_name (skill_name)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS AI_SERVICE (
    service_id INT NOT NULL AUTO_INCREMENT,
    service_name VARCHAR(150) NOT NULL,
    service_description TEXT NULL,
    PRIMARY KEY (service_id),
    UNIQUE KEY uq_ai_service_name (service_name)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS PROJECT (
    project_id INT NOT NULL AUTO_INCREMENT,
    project_title VARCHAR(200) NOT NULL,
    project_description TEXT NOT NULL,
    budget_min DECIMAL(12,2) NOT NULL,
    budget_max DECIMAL(12,2) NOT NULL,
    project_status VARCHAR(30) NOT NULL DEFAULT 'open',
    deadline DATE NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (project_id),
    CONSTRAINT chk_project_budget_min CHECK (budget_min >= 0),
    CONSTRAINT chk_project_budget_max CHECK (budget_max >= budget_min),
    CONSTRAINT chk_project_status CHECK (project_status IN ('open', 'in_progress', 'completed', 'cancelled'))
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS USER_PROJECT (
    project_id INT NOT NULL,
    user_id INT NOT NULL,
    PRIMARY KEY (project_id, user_id),
    UNIQUE KEY uq_user_project_project (project_id),
    CONSTRAINT fk_user_project_project FOREIGN KEY (project_id) REFERENCES PROJECT (project_id)
        ON UPDATE CASCADE ON DELETE CASCADE,
    CONSTRAINT fk_user_project_client FOREIGN KEY (user_id) REFERENCES CLIENT (user_id)
        ON UPDATE CASCADE ON DELETE RESTRICT
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS FREELANCER_SKILL (
    user_id INT NOT NULL,
    skill_id INT NOT NULL,
    PRIMARY KEY (user_id, skill_id),
    CONSTRAINT fk_freelancer_skill_freelancer FOREIGN KEY (user_id) REFERENCES FREELANCER (user_id)
        ON UPDATE CASCADE ON DELETE CASCADE,
    CONSTRAINT fk_freelancer_skill_skill FOREIGN KEY (skill_id) REFERENCES AI_SKILL (skill_id)
        ON UPDATE CASCADE ON DELETE RESTRICT
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS PROJECT_REQUIREMENT (
    project_id INT NOT NULL,
    skill_id INT NOT NULL,
    requirement_description TEXT NULL,
    required_proficiency VARCHAR(50) NOT NULL,
    PRIMARY KEY (project_id, skill_id),
    CONSTRAINT fk_project_requirement_project FOREIGN KEY (project_id) REFERENCES PROJECT (project_id)
        ON UPDATE CASCADE ON DELETE CASCADE,
    CONSTRAINT fk_project_requirement_skill FOREIGN KEY (skill_id) REFERENCES AI_SKILL (skill_id)
        ON UPDATE CASCADE ON DELETE RESTRICT,
    CONSTRAINT chk_required_proficiency CHECK (required_proficiency IN ('beginner', 'intermediate', 'advanced', 'expert'))
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS PROPOSAL (
    proposal_id INT NOT NULL AUTO_INCREMENT,
    project_id INT NOT NULL,
    user_id INT NOT NULL,
    proposed_amount DECIMAL(12,2) NOT NULL,
    estimated_duration VARCHAR(100) NOT NULL,
    cover_letter TEXT NULL,
    proposal_status VARCHAR(30) NOT NULL DEFAULT 'pending',
    submitted_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (proposal_id),
    UNIQUE KEY uq_proposal_project_freelancer (project_id, user_id),
    CONSTRAINT fk_proposal_project FOREIGN KEY (project_id) REFERENCES PROJECT (project_id)
        ON UPDATE CASCADE ON DELETE CASCADE,
    CONSTRAINT fk_proposal_freelancer FOREIGN KEY (user_id) REFERENCES FREELANCER (user_id)
        ON UPDATE CASCADE ON DELETE RESTRICT,
    CONSTRAINT chk_proposed_amount CHECK (proposed_amount >= 0),
    CONSTRAINT chk_proposal_status CHECK (proposal_status IN ('pending', 'accepted', 'rejected', 'withdrawn'))
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS ASSIGNMENT (
    assignment_id INT NOT NULL AUTO_INCREMENT,
    proposal_id INT NOT NULL,
    agreed_amount DECIMAL(12,2) NOT NULL,
    assigned_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    assignment_status VARCHAR(30) NOT NULL DEFAULT 'in_progress',
    start_date DATE NULL,
    completion_date DATE NULL,
    PRIMARY KEY (assignment_id),
    UNIQUE KEY uq_assignment_proposal (proposal_id),
    CONSTRAINT fk_assignment_proposal FOREIGN KEY (proposal_id) REFERENCES PROPOSAL (proposal_id)
        ON UPDATE CASCADE ON DELETE RESTRICT,
    CONSTRAINT chk_agreed_amount CHECK (agreed_amount >= 0),
    CONSTRAINT chk_assignment_status CHECK (assignment_status IN ('in_progress', 'completed', 'cancelled')),
    CONSTRAINT chk_assignment_dates CHECK (completion_date IS NULL OR start_date IS NULL OR completion_date >= start_date)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS PAYMENT (
    payment_id INT NOT NULL AUTO_INCREMENT,
    assignment_id INT NOT NULL,
    amount DECIMAL(12,2) NOT NULL,
    payment_date DATETIME NULL,
    payment_method VARCHAR(50) NOT NULL,
    payment_status VARCHAR(30) NOT NULL DEFAULT 'pending',
    transaction_reference VARCHAR(100) NULL,
    PRIMARY KEY (payment_id),
    UNIQUE KEY uq_payment_transaction_reference (transaction_reference),
    CONSTRAINT fk_payment_assignment FOREIGN KEY (assignment_id) REFERENCES ASSIGNMENT (assignment_id)
        ON UPDATE CASCADE ON DELETE RESTRICT,
    CONSTRAINT chk_payment_amount CHECK (amount > 0),
    CONSTRAINT chk_payment_method CHECK (payment_method IN ('bank_transfer', 'credit_card', 'paypal')),
    CONSTRAINT chk_payment_status CHECK (payment_status IN ('pending', 'completed', 'failed', 'refunded'))
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS REVIEW (
    review_id INT NOT NULL AUTO_INCREMENT,
    assignment_id INT NOT NULL,
    reviewer_user_id INT NOT NULL,
    reviewed_user_id INT NOT NULL,
    rating TINYINT NOT NULL,
    review_comment TEXT NULL,
    review_date DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (review_id),
    CONSTRAINT fk_review_assignment FOREIGN KEY (assignment_id) REFERENCES ASSIGNMENT (assignment_id)
        ON UPDATE CASCADE ON DELETE RESTRICT,
    CONSTRAINT fk_review_reviewer FOREIGN KEY (reviewer_user_id) REFERENCES `USER` (user_id)
        ON UPDATE CASCADE ON DELETE RESTRICT,
    CONSTRAINT fk_review_reviewed FOREIGN KEY (reviewed_user_id) REFERENCES `USER` (user_id)
        ON UPDATE CASCADE ON DELETE RESTRICT,
    CONSTRAINT chk_review_rating CHECK (rating BETWEEN 1 AND 5),
    CONSTRAINT chk_review_different_users CHECK (reviewer_user_id <> reviewed_user_id)
) ENGINE=InnoDB;




INSERT INTO AI_SKILL (skill_name, skill_description) VALUES

('Python for AI', 'Developing AI applications and machine learning solutions using Python.'),
('R Programming', 'Statistical computing and AI development using R.'),
('SQL for AI', 'Database querying, data extraction and preparation for AI systems.'),
('Data Analysis', 'Analysing datasets to identify patterns, trends and insights.'),
('Data Cleaning', 'Cleaning, transforming and preparing datasets for AI applications.'),
('Data Visualization', 'Creating visual representations of data and analytical results.'),
('Exploratory Data Analysis', 'Investigating datasets to discover patterns and relationships.'),
('Statistical Analysis', 'Applying statistical methods to analyse and interpret data.'),
('Feature Engineering', 'Creating and selecting useful features for machine learning models.'),
('Big Data Analytics', 'Processing and analysing large-scale datasets.'),

('Machine Learning', 'Developing predictive models using machine learning algorithms.'),
('Supervised Learning', 'Building models using labelled training datasets.'),
('Unsupervised Learning', 'Discovering patterns in unlabelled datasets.'),
('Reinforcement Learning', 'Training intelligent agents using rewards and interactions.'),
('Deep Learning', 'Developing neural network-based learning systems.'),
('Neural Networks', 'Designing and implementing artificial neural network architectures.'),
('Transfer Learning', 'Adapting pretrained models to new tasks.'),
('Federated Learning', 'Training machine learning models across distributed devices or datasets.'),
('Time Series Forecasting', 'Predicting future values using historical time-dependent data.'),
('Predictive Analytics', 'Building models to predict future outcomes and behaviour.'),
('Recommendation Systems', 'Developing personalised product, content and service recommendations.'),
('Anomaly Detection', 'Identifying unusual patterns and suspicious activities in data.'),
('Classification Models', 'Developing models that assign data to predefined categories.'),
('Regression Models', 'Predicting continuous numerical values using machine learning.'),
('Clustering', 'Grouping similar data points using unsupervised learning.'),
('Hyperparameter Optimization', 'Tuning machine learning models for improved performance.'),

('TensorFlow', 'Building and training machine learning and deep learning models using TensorFlow.'),
('PyTorch', 'Developing deep learning models using the PyTorch framework.'),
('Scikit-learn', 'Implementing traditional machine learning algorithms using Scikit-learn.'),
('Keras', 'Building neural networks using the Keras deep learning API.'),
('XGBoost', 'Developing gradient boosting models for predictive analytics.'),
('LightGBM', 'Building efficient gradient boosting machine learning models.'),
('Hugging Face', 'Using pretrained models, datasets and tools from the Hugging Face ecosystem.'),
('JAX', 'Developing high-performance machine learning applications using JAX.'),

('Natural Language Processing', 'Building systems that understand and process human language.'),
('Text Classification', 'Categorising documents, messages and other textual data.'),
('Sentiment Analysis', 'Identifying opinions, emotions and sentiment in text.'),
('Named Entity Recognition', 'Identifying people, organisations, locations and other entities in text.'),
('Text Summarization', 'Generating concise summaries from documents and articles.'),
('Machine Translation', 'Developing automated translation systems between languages.'),
('Chatbot Development', 'Building conversational AI assistants and chatbot applications.'),
('Speech Recognition', 'Converting spoken language into written text.'),
('Text-to-Speech', 'Converting written text into natural-sounding speech.'),
('Voice AI Development', 'Developing voice-based intelligent assistants and applications.'),
('Information Retrieval', 'Building systems that retrieve relevant information from large collections.'),
('Semantic Search', 'Finding information based on meaning and context rather than exact keywords.'),

('Generative AI', 'Developing applications that generate text, images, audio and other content.'),
('Large Language Models', 'Working with large language models for intelligent applications.'),
('LLM Fine-Tuning', 'Customising pretrained language models for specialised tasks.'),
('Prompt Engineering', 'Designing and optimising prompts for generative AI systems.'),
('RAG Development', 'Building retrieval-augmented generation applications using external knowledge sources.'),
('AI Agents', 'Developing autonomous or semi-autonomous agents that perform tasks using AI.'),
('Multi-Agent Systems', 'Building systems where multiple AI agents collaborate to complete tasks.'),
('AI Workflow Automation', 'Automating business and technical workflows using AI.'),
('OpenAI API Integration', 'Integrating OpenAI models and services into applications.'),
('Google Gemini API', 'Integrating Google Gemini models into software applications.'),
('Anthropic Claude API', 'Integrating Claude models into software applications.'),
('Local LLM Deployment', 'Running and managing language models on local infrastructure.'),
('Vector Databases', 'Storing and retrieving vector embeddings for AI applications.'),
('AI Application Development', 'Building complete software applications powered by artificial intelligence.'),

('Computer Vision', 'Developing AI systems that interpret images and visual information.'),
('Image Classification', 'Classifying images into predefined categories.'),
('Object Detection', 'Detecting and locating objects within images and video.'),
('Image Segmentation', 'Identifying and separating objects or regions within images.'),
('Facial Recognition', 'Developing systems for facial identification and verification.'),
('Optical Character Recognition', 'Extracting text from scanned documents and images.'),
('Image Processing', 'Enhancing, analysing and manipulating digital images.'),
('Video Analytics', 'Analysing video streams using computer vision techniques.'),
('Pose Estimation', 'Detecting human or object positions and body movements.'),
('Generative Image AI', 'Generating and editing images using generative AI models.'),
('Stable Diffusion', 'Creating and customising image generation workflows using Stable Diffusion.'),
('Image Restoration', 'Restoring damaged, blurry or low-quality images using AI.'),

('Data Engineering', 'Building data pipelines and infrastructure for AI applications.'),
('ETL Development', 'Extracting, transforming and loading data into analytical systems.'),
('Data Pipeline Development', 'Creating automated pipelines for collecting and processing data.'),
('MLOps', 'Managing machine learning development, deployment and operations.'),
('Model Deployment', 'Deploying trained machine learning models into production environments.'),
('Model Monitoring', 'Monitoring machine learning models for performance and reliability.'),
('Model Optimization', 'Improving model efficiency, speed and resource consumption.'),
('MLflow', 'Managing machine learning experiments and model lifecycles.'),
('Kubeflow', 'Building and managing machine learning workflows on Kubernetes.'),
('Docker for AI', 'Containerising AI applications and machine learning environments.'),
('Kubernetes for AI', 'Orchestrating containerised machine learning workloads.'),
('Cloud AI Development', 'Building and deploying AI solutions on cloud platforms.'),
('AWS AI Services', 'Developing AI applications using Amazon Web Services AI tools.'),
('Google Cloud AI', 'Building AI applications using Google Cloud AI services.'),
('Microsoft Azure AI', 'Developing intelligent applications using Microsoft Azure AI services.'),

('AI Automation with n8n', 'Creating AI-powered workflows and integrations using n8n.'),
('AI Automation with Make', 'Automating business processes using Make and AI integrations.'),
('AI Automation with Zapier', 'Building automated workflows using Zapier and AI services.'),
('Robotic Process Automation', 'Automating repetitive business processes using software robots.'),
('AI API Integration', 'Connecting AI services with web applications and external systems.'),
('AI-Powered Web Development', 'Building web applications with integrated artificial intelligence.'),
('AI-Powered Mobile Development', 'Developing mobile applications with AI-powered features.'),
('AI Integration with PHP', 'Integrating machine learning and generative AI services into PHP applications.'),
('AI Integration with JavaScript', 'Building AI-powered applications using JavaScript and web technologies.'),

('Recommender System Development', 'Designing personalised recommendation engines.'),
('Fraud Detection', 'Building AI systems to identify fraudulent transactions and activities.'),
('Cybersecurity AI', 'Applying artificial intelligence to threat detection and security analysis.'),
('AI for Healthcare', 'Developing AI applications for healthcare and medical data analysis.'),
('Financial Machine Learning', 'Applying machine learning to financial analysis and forecasting.'),
('Geospatial AI', 'Analysing geographic and satellite data using artificial intelligence.'),
('AI for Agriculture', 'Developing AI applications for agricultural monitoring and optimisation.'),
('Predictive Maintenance', 'Predicting equipment failures using sensor data and machine learning.'),

('AI Model Evaluation', 'Evaluating model accuracy, reliability and performance.'),
('AI Testing', 'Testing AI applications, models and intelligent systems.'),
('Responsible AI', 'Developing AI systems with fairness, transparency and accountability.'),
('AI Ethics', 'Addressing ethical considerations in artificial intelligence development.'),
('Explainable AI', 'Making AI model predictions interpretable and understandable.'),
('AI Data Annotation', 'Labelling and annotating datasets for machine learning training.'),
('Synthetic Data Generation', 'Creating artificial datasets for AI training and testing.'),
('AI Research', 'Researching algorithms, models and emerging artificial intelligence techniques.'),
('AI Technical Writing', 'Creating technical documentation and educational material for AI systems.'),
('Robotics and AI', 'Developing intelligent robotic systems and autonomous applications.'),
('Internet of Things AI', 'Integrating AI with connected devices and sensor-based systems.'),
('Edge AI', 'Deploying machine learning models on resource-constrained edge devices.');

